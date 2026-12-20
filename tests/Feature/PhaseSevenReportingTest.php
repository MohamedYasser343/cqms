<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\CommerceReporting;
use App\Domain\Inventory;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests: reports and CSV exports reconcile with the ledger, paginate and keep filters, and load display currency once.
 */
class PhaseSevenReportingTest extends TestCase
{
    use DatabaseMigrations;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create(['name' => '=Cashier', 'roles' => ['admin'], 'active' => true]);
        (new Administration($this->actor))->settings(['organization' => 'Test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => '=Bank', 'kind' => 'noncash', 'reference_required' => 1]);
    }

    private function keyed(array $data): array
    {
        return $data + ['request_key' => (string) Str::uuid()];
    }

    public function test_commerce_money_breakdowns_and_export_reconcile_without_mixing_supplier_payments(): void
    {
        Carbon::setTestNow('2026-10-01 12:00:00');
        try {
            $inventory = new Inventory($this->actor);
            $item = $inventory->item($this->keyed(['code' => 'PH7', 'name' => 'Product', 'unit' => 'piece', 'kind' => 'retail', 'price' => 1000, 'active' => 1]));
            $buy = new Purchasing($this->actor);
            $supplier = $buy->supplier($this->keyed(['name' => 'Supplier', 'contact' => '010']));
            $purchase = $buy->create($this->keyed(['supplier_id' => $supplier, 'lines' => [['item_id' => $item, 'quantity' => '4', 'unit_price' => 200]]]));
            $buy->receive($purchase, $this->keyed(['line_id' => DB::table('purchase_lines')->value('id'), 'quantity' => '4']));
            $buy->pay($purchase, $this->keyed(['amount' => 400, 'method_id' => 1, 'external_reference' => '=SUPPLIER']));
            $customer = (new Operations($this->actor))->customer(['name' => 'Buyer', 'contact' => '010']);
            $sales = new ProductSales($this->actor);
            $sale = $sales->create($this->keyed(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '2']]]));
            $payment = $sales->collect($sale, $this->keyed(['amount' => 2000, 'method_id' => 1, 'external_reference' => '=COLLECTION']));
            Carbon::setTestNow('2026-10-02 12:00:00');
            $sales->returnGoods($sale, $this->keyed(['line_id' => DB::table('product_sale_lines')->value('id'), 'quantity' => '1', 'disposition' => 'restock', 'reason' => 'Customer return']));
            $refund = $sales->refund($sale, $this->keyed(['payment_id' => $payment, 'amount' => 1000, 'external_reference' => 'REFUND', 'reason' => 'Actual refund']));
            $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get('/commerce/print/settlement/'.$refund.'?paper=receipt')->assertOk()->assertSee('class="receipt"', false)->assertSee(DB::table('commerce_settlements')->where('id', $payment)->value('reference'))->assertSee('=Cashier');
            $report = CommerceReporting::data('2026-10-01 00:00:00', '2026-10-01 23:59:59');
            $this->assertArrayHasKey('money', $report);
            $rows = collect($report['money'])->keyBy('kind');
            $this->assertSame(2000, $rows['sale']->gross);
            $this->assertSame(0, $rows['sale']->refunds);
            $this->assertSame(2000, $rows['sale']->net);
            $this->assertSame(400, $rows['purchase']->net);
            $current = collect(CommerceReporting::data('2026-10-01 00:00:00', '2026-10-02 23:59:59')['money'])->keyBy('kind');
            $this->assertSame(1000, $current['sale']->net);
            $this->assertSame(1000, $current['sale']->refunds);
            $csv = $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get('/commerce/export?from=2026-10-01&to=2026-10-01')->assertOk()->streamedContent();
            $this->assertStringContainsString('2026-10-01', $csv);
            $this->assertStringContainsString("'=Cashier", $csv);
            $this->assertStringContainsString("'=Bank", $csv);
            $this->assertStringContainsString(DB::table('purchases')->value('reference'), $csv);
            $this->assertStringContainsString(DB::table('product_sales')->value('reference'), $csv);
            $records = $this->get('/commerce/settlements/export?from=2026-10-01&to=2026-10-01')->assertOk()->streamedContent();
            $this->assertStringContainsString("'=COLLECTION", $records);
            $this->assertStringNotContainsString('REFUND', $records);
            $this->get('/admin/reports?from=2026-10-01&to=2026-10-01')->assertOk()->assertSee('Commerce money by cashier and session')->assertSee('/commerce/print/settlement/'.$payment, false);
            foreach (['reviewer', 'manager'] as $role) {
                $user = User::factory()->create(['roles' => [$role], 'active' => true]);
                $this->actingAs($user)->get('/commerce/settlements/export')->assertOk();
            }
            $this->actingAs($this->actor)->get('/admin/reports')->assertOk()->assertSee('Supplier balances owed')->assertSee('Product refunds owed');
            $this->get('/admin/dashboard')->assertOk()->assertSee('Record a purchase');
            $cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
            $this->actingAs($cashier)->get('/commerce/settlements/export')->assertForbidden();
            $this->get('/admin/dashboard')->assertOk()->assertDontSee('Supplier balances owed');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_inventory_catalog_is_paginated_and_search_can_reach_later_items(): void
    {
        $inventory = new Inventory($this->actor);
        for ($index = 0; $index < 26; $index++) {
            $inventory->item($this->keyed(['code' => sprintf('PAGE-%02d', $index), 'name' => sprintf('Item %02d', $index), 'unit' => 'piece', 'kind' => 'retail', 'price' => 100, 'active' => 1]));
        }
        $first = $this->actingAs($this->actor)->withSession(['locale' => 'en'])->get('/admin/inventory')->assertOk();
        $this->assertSame(20, substr_count($first->getContent(), 'data-stock-row='));
        $this->assertSame(0, substr_count($first->getContent(), 'action="http://localhost:8000/actions/stock-item/'));
        $this->get('/admin/inventory?items_page=2')->assertOk()->assertSee('data-stock-row="26"', false)->assertDontSee('data-stock-row="1"', false);
        $this->get('/admin/inventory?q=PAGE-25')->assertOk()->assertSee('data-stock-row="26"', false)->assertDontSee('data-stock-row="1"', false);
        $this->get('/admin/inventory?item=26')->assertOk()->assertSee('/actions/stock-item/26', false);
    }

    public function test_report_balance_pages_keep_all_documents_in_the_filtered_export(): void
    {
        $inventory = new Inventory($this->actor);
        $item = $inventory->item($this->keyed(['code' => 'MANY', 'name' => 'Many sales', 'unit' => 'piece', 'kind' => 'retail', 'price' => 100, 'active' => 1]));
        $inventory->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '30', 'unit_cost' => 20, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Buyer', 'contact' => '010']);
        $sales = new ProductSales($this->actor);
        for ($index = 0; $index < 26; $index++) {
            $sales->create($this->keyed(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
        }
        $last = DB::table('product_sales')->orderByDesc('id')->value('reference');
        $this->actingAs($this->actor)->get('/admin/reports')->assertOk()->assertDontSee($last);
        $this->get('/admin/reports?balances_page=2')->assertOk()->assertSee($last);
        $csv = $this->get('/commerce/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($last, $csv);
        $this->assertSame(2600, CommerceReporting::balances(Operations::now())['Product customer balances']);
    }

    public function test_product_catalog_loads_display_currency_once_instead_of_per_option(): void
    {
        $inventory = new Inventory($this->actor);
        for ($index = 0; $index < 30; $index++) {
            $inventory->item($this->keyed(['code' => 'QUERY-'.$index, 'name' => 'Product '.$index, 'unit' => 'piece', 'kind' => 'retail', 'price' => 100, 'active' => 1]));
        }
        DB::enableQueryLog();
        $this->actingAs($this->actor)->get('/admin/product-sales')->assertOk();
        $queries = collect(DB::getQueryLog())->filter(static fn (array $query): bool => str_contains($query['query'], '"settings"'))->count();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(5, $queries);
    }

    public function test_employee_movement_history_is_not_limited_by_the_service_picker_page(): void
    {
        $worker = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $employee = DB::table('employees')->insertGetId(['user_id' => $worker->id, 'code' => 'WORKER', 'name' => 'Worker', 'active' => 1]);
        $inventory = new Inventory($this->actor);
        $item = $inventory->item($this->keyed(['code' => 'HISTORY', 'name' => 'Material', 'unit' => 'litre', 'kind' => 'material', 'price' => 0, 'active' => 1]));
        $inventory->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 20, 'reason' => 'Opening stock']));
        $operations = new Operations($this->actor);
        $service = $operations->service(['code' => 'HISTORY-S', 'name' => 'Service', 'price' => 100, 'policy' => 'flexible', 'active' => 1]);
        $customer = $operations->customer(['name' => 'Buyer', 'contact' => '010']);
        for ($index = 0; $index < 27; $index++) {
            $order = $operations->draft(['customer_id' => $customer, 'lines' => [['service_id' => $service, 'employee_id' => $index < 26 ? $employee : null]]]);
            $operations->issue($order, ['policy' => 'flexible']);
            $line = DB::table('order_lines')->where('order_id', $order)->value('id');
            $operations->work($line, 'start', ['reason' => 'Started service']);
            $inventory->consume($item, $this->keyed(['line_id' => $line, 'quantity' => '0.01', 'kind' => 'consumption', 'reason' => $index === 26 ? 'Other employee material' : 'Own material history '.$index]));
        }
        foreach ([1, 2] as $page) {
            $this->actingAs($worker)->get('/admin/inventory?service_page='.$page)->assertOk()->assertSee('Own material history 0')->assertSee('Own material history 25')->assertDontSee('Other employee material');
        }
    }
}
