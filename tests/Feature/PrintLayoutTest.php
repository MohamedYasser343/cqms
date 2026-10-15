<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Inventory;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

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

    public function test_invalid_print_dimensions_are_rejected_on_both_document_types(): void
    {
        foreach ([$this->paths[0], $this->paths[2]] as $path) {
            foreach (['width=0', 'width=101', 'width=58;display:none', 'margin=-1', 'margin=21', 'paper=unknown'] as $query) {
                $this->actingAs($this->actor)->getJson($path.'?'.$query)->assertUnprocessable();
            }
        }
    }
}
