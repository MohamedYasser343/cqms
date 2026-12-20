<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\DailyOperations;
use App\Domain\Inventory;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests: receipt/print layouts support per-job width, margins and A4/A5 sizes, show customer or supplier identity only when appropriate, and never post or change defaults.
 */
class PrintLayoutTest extends TestCase
{
    use DatabaseMigrations;

    private User $actor;

    private array $paths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($this->actor))->settings(['organization' => 'Print test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        $op = new Operations($this->actor);
        $customer = $op->customer(['name' => 'Buyer', 'contact' => '010']);
        $service = $op->service(['code' => 'S', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $op->draft(['customer_id' => $customer, 'lines' => [['service_id' => $service]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $payment = $op->payment($order, $this->keyed(['amount' => 500, 'method_id' => 1, 'external_reference' => 'SERVICE']));
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->keyed(['code' => 'P', 'name' => 'Product', 'kind' => 'retail', 'unit' => 'piece', 'price' => 1000, 'active' => 1]));
        $stock->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 200, 'reason' => 'Opening stock']));
        $sale = (new ProductSales($this->actor))->create($this->keyed(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 500, 'method_id' => 1, 'external_reference' => 'PRODUCT']]));
        $settlement = DB::table('commerce_settlements')->value('id');
        $this->paths = ['/print/order/'.$order, '/print/payment/'.$payment, '/commerce/print/sale/'.$sale, '/commerce/print/settlement/'.$settlement];
    }

    private function keyed(array $data): array
    {
        return $data + ['request_key' => (string) Str::uuid()];
    }

    public function test_each_document_supports_per_job_printer_width_and_margins_without_posting_or_changing_defaults(): void
    {
        foreach ($this->paths as $path) {
            $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get($path.'?paper=receipt&width=58&margin=1')->assertOk()->assertSee('class="receipt"', false)->assertSee('data-receipt-width="58"', false)->assertSee('margin:1mm', false)->assertSee('Choose the printer and matching paper in your browser print dialog.');
            $this->get($path.'?paper=receipt&width=100&margin=3')->assertOk()->assertSee('data-receipt-width="100"', false);
            $this->get($path)->assertOk()->assertSee('data-receipt-width="80"', false);
        }
        $this->assertSame('80', DB::table('settings')->where('key', 'receipt_width')->value('value'));
        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame(1, DB::table('commerce_settlements')->count());
        $this->assertSame(1000, (int) DB::table('stock_items')->value('quantity'));
    }

    public function test_customer_identity_prints_only_for_registered_customers_on_all_document_layouts(): void
    {
        $service = DB::table('services')->value('id');
        $order = (new DailyOperations($this->actor))->serviceOrder($this->keyed([
            'collect_now' => '1',
            'lines' => [['service_id' => $service]],
            'checkout' => ['method_id' => 1, 'external_reference' => 'ANONYMOUS-SERVICE'],
        ]));
        $payment = DB::table('payments')->where('order_id', $order)->value('id');
        $sale = (new ProductSales($this->actor))->create($this->keyed([
            'lines' => [['item_id' => DB::table('stock_items')->value('id'), 'quantity' => '1']],
            'checkout' => ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'ANONYMOUS-PRODUCT'],
        ]));
        $settlement = DB::table('commerce_settlements')->where('document_type', 'sale')->where('document_id', $sale)->value('id');
        $anonymousPaths = ['/print/order/'.$order, '/print/payment/'.$payment, '/commerce/print/sale/'.$sale, '/commerce/print/settlement/'.$settlement];

        foreach (['a4', 'a5', 'receipt'] as $paper) {
            foreach ($anonymousPaths as $path) {
                $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get($path.'?paper='.$paper.'&width=58')
                    ->assertOk()
                    ->assertDontSee('<dt>Customer</dt>', false)
                    ->assertDontSee('Walk-in');
            }
            foreach ($this->paths as $path) {
                $this->get($path.'?paper='.$paper.'&width=58')
                    ->assertOk()
                    ->assertSee('<dt>Customer</dt>', false)
                    ->assertSee('Buyer');
            }
        }
    }

    public function test_purchase_documents_keep_the_supplier_identity_on_all_layouts(): void
    {
        $purchasing = new Purchasing($this->actor);
        $supplier = $purchasing->supplier($this->keyed(['name' => 'Print supplier', 'contact' => '020']));
        $purchase = $purchasing->create($this->keyed([
            'supplier_id' => $supplier,
            'lines' => [['item_id' => DB::table('stock_items')->value('id'), 'quantity' => '1', 'unit_price' => 200]],
        ]));
        foreach (['a4', 'a5', 'receipt'] as $paper) {
            $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get('/commerce/print/purchase/'.$purchase.'?paper='.$paper.'&width=58')
                ->assertOk()
                ->assertSee('<dt>Supplier</dt>', false)
                ->assertSee('Print supplier');
        }
    }

    public function test_all_print_paths_offer_real_a5_and_a4_paper_sizes(): void
    {
        foreach ($this->paths as $path) {
            foreach (['a5' => 'A5', 'a4' => 'A4'] as $paper => $size) {
                $this->actingAs($this->actor)->get($path.'?paper='.$paper)->assertOk()->assertSee('@page{size:'.$size.';margin:12mm}', false)->assertSee('data-paper="'.$paper.'"', false);
            }
        }
    }

    public function test_invalid_print_dimensions_are_rejected_on_both_document_types(): void
    {
        foreach ([$this->paths[0], $this->paths[2]] as $path) {
            foreach (['width=0', 'width=101', 'width=58;display:none', 'margin=-1', 'margin=21', 'paper=unknown'] as $query) {
                $this->actingAs($this->actor)->getJson($path.'?'.$query)->assertUnprocessable();
            }
        }
    }

    public function test_discounted_service_receipt_keeps_historical_gross_after_order_revision(): void
    {
        $service = DB::table('services')->value('id');
        $order = (new DailyOperations($this->actor))->serviceOrder($this->keyed(['customer_id' => DB::table('customers')->value('id'), 'collect_now' => '2', 'lines' => [['service_id' => $service]], 'discount' => ['kind' => 'percent', 'percent' => '20'], 'checkout' => ['amount' => 400, 'method_id' => 1, 'external_reference' => 'DISCOUNTED']]));
        $payment = DB::table('payments')->where('order_id', $order)->value('id');
        (new Operations($this->actor))->revise($order, ['customer_accepted' => true, 'reason' => 'Add another requested service', 'line' => ['service_id' => $service]]);
        foreach (['a4', 'a5', 'receipt'] as $paper) {
            $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get('/print/payment/'.$payment.'?paper='.$paper.'&width=58')->assertOk()
                ->assertSee('<td>Original total</td><td><bdi>EGP 10.00</bdi>', false)
                ->assertSee('<td>Discount</td><td><bdi>EGP 2.00</bdi>', false)
                ->assertSee('<td>Net total</td><td><bdi>EGP 8.00</bdi>', false);
            $this->get('/print/order/'.$order.'?paper='.$paper.'&width=58')->assertOk()
                ->assertSee('<td>Original total</td><td><bdi>EGP 20.00</bdi>', false);
        }
    }

    public function test_discounted_product_receipts_show_original_discount_and_net_without_anonymous_customer(): void
    {
        $sale = (new ProductSales($this->actor))->create($this->keyed(['lines' => [['item_id' => DB::table('stock_items')->value('id'), 'quantity' => '1']], 'discount' => ['kind' => 'fixed', 'amount' => 250], 'checkout' => ['amount' => 750, 'method_id' => 1, 'external_reference' => 'DISCOUNT-SALE']]));
        $payment = DB::table('commerce_settlements')->where('document_id', $sale)->where('document_type', 'sale')->value('id');
        foreach (['a4', 'a5', 'receipt'] as $paper) {
            foreach (['/commerce/print/sale/'.$sale, '/commerce/print/settlement/'.$payment] as $path) {
                $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get($path.'?paper='.$paper.'&width=58')->assertOk()
                    ->assertSee('<td>Original total</td><td><bdi>EGP 10.00</bdi>', false)
                    ->assertSee('<td>Discount</td><td><bdi>EGP 2.50</bdi>', false)
                    ->assertSee('<td>Net total</td><td><bdi>EGP 7.50</bdi>', false)
                    ->assertDontSee('<dt>Customer</dt>', false)->assertDontSee('Walk-in');
            }
        }
    }
}
