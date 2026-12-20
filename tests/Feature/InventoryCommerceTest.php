<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\CommerceReporting;
use App\Domain\Inventory;
use App\Domain\Ledger;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Feature tests: stock receipts, sales, returns, supplier money, weighted cost and oversell protection reconcile exactly in integer money.
 */
class InventoryCommerceTest extends TestCase
{
    use DatabaseMigrations;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($this->actor))->settings(['organization' => 'Stock test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        DB::table('payment_methods')->insert(['code' => 'CASH', 'name' => 'Cash', 'kind' => 'cash', 'reference_required' => 0]);
        DB::table('drawers')->insert(['code' => 'MAIN', 'name' => 'Main', 'active' => 1]);
    }

    private function data(array $data): array
    {
        return $data + ['request_key' => (string) Str::uuid()];
    }

    public function test_receipts_sales_returns_and_supplier_money_reconcile_without_fabricating_payments(): void
    {
        $stock = new Inventory($this->actor);
        $buy = new Purchasing($this->actor);
        $sell = new ProductSales($this->actor);
        $item = $stock->item($this->data(['code' => 'ITEM', 'name' => 'Product', 'kind' => 'retail', 'unit' => 'piece', 'price' => 500, 'active' => 1]));
        $supplier = $buy->supplier($this->data(['name' => 'Supplier', 'contact' => '010']));
        $purchase = $buy->create($this->data(['supplier_id' => $supplier, 'lines' => [['item_id' => $item, 'quantity' => '10', 'unit_price' => 200]]]));
        $line = (int) DB::table('purchase_lines')->where('purchase_id', $purchase)->value('id');
        $receive = $this->data(['line_id' => $line, 'quantity' => '6']);
        $receipt = $buy->receive($purchase, $receive);
        $this->assertSame($receipt, $buy->receive($purchase, $receive));
        $this->assertSame(6000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $this->assertSame(1200, $buy->balance($purchase)['due']);
        $this->assertSame(0, DB::table('commerce_settlements')->count());
        $buy->receive($purchase, $this->data(['line_id' => $line, 'quantity' => '4']));
        $buy->pay($purchase, $this->data(['amount' => 1000, 'method_id' => 1, 'external_reference' => 'BANK-1']));
        $this->assertSame(1000, $buy->balance($purchase)['due']);
        $op = new Operations($this->actor);
        $customer = $op->customer(['name' => 'Buyer', 'contact' => '011']);
        $session = $op->openSession(['drawer_id' => 1, 'opening_float' => 1000]);
        $sale = $sell->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '2']]]));
        $saleLine = (int) DB::table('product_sale_lines')->where('sale_id', $sale)->value('id');
        $payment = $sell->collect($sale, $this->data(['amount' => 1000, 'tendered' => 1200, 'method_id' => 2]));
        $this->assertSame(200, (int) DB::table('commerce_settlements')->where('id', $payment)->value('change'));
        $this->assertSame(2000, Ledger::expected($session));
        $sell->returnGoods($sale, $this->data(['line_id' => $saleLine, 'quantity' => '1', 'disposition' => 'restock', 'reason' => 'Customer returned item']));
        $this->assertSame(9000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $this->assertSame(500, $sell->balance($sale)['refund_due']);
        $sell->refund($sale, $this->data(['payment_id' => $payment, 'amount' => 500, 'reason' => 'Returned item', 'method_id' => 2]));
        $this->assertSame(1500, Ledger::expected($session));
        $buy->returnGoods($purchase, $this->data(['line_id' => $line, 'quantity' => '1', 'reason' => 'Supplier return']));
        $this->assertSame(800, $buy->balance($purchase)['due']);
        $this->assertSame(8000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $this->assertSame(1600, (int) DB::table('stock_items')->where('id', $item)->value('stock_value'));
        $this->assertSame(8000, (int) DB::table('stock_movements')->where('item_id', $item)->sum('quantity'));
    }

    public function test_material_consumption_returns_and_weighted_cost_are_exact(): void
    {
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'MAT', 'name' => 'Material', 'unit' => 'litre', 'kind' => 'material', 'price' => 0, 'active' => 1]));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '1.5', 'unit_cost' => 200, 'reason' => 'Opening stock']));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '0.5', 'unit_cost' => 400, 'reason' => 'Opening stock']));
        $this->assertSame(500, (int) DB::table('stock_items')->where('id', $item)->value('stock_value'));
        $op = new Operations($this->actor);
        $service = $op->service(['code' => 'S', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $op->draft(['customer_id' => $op->customer(['name' => 'Client', 'contact' => '010']), 'lines' => [['service_id' => $service]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $line = (int) DB::table('order_lines')->where('order_id', $order)->value('id');
        $op->work($line, 'start', ['reason' => 'Manager started work']);
        $movement = $stock->consume($item, $this->data(['line_id' => $line, 'quantity' => '0.5', 'kind' => 'consumption', 'reason' => 'Used during service']));
        $this->assertSame(-125, (int) DB::table('stock_movements')->where('id', $movement)->value('value'));
        $stock->returnMaterial($movement, $this->data(['quantity' => '0.2', 'reason' => 'Unused material']));
        $this->assertSame(1700, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $this->assertSame(425, (int) DB::table('stock_items')->where('id', $item)->value('stock_value'));
        $this->expectException(ValidationException::class);
        $stock->returnMaterial($movement, $this->data(['quantity' => '0.4', 'reason' => 'Too much']));
    }

    public function test_no_stock_oversell_key_reuse_or_review_mutation(): void
    {
        $stock = new Inventory($this->actor);
        $data = $this->data(['code' => 'P', 'name' => 'Product', 'unit' => 'piece', 'kind' => 'retail', 'price' => 200, 'active' => 1]);
        $item = $stock->item($data);
        try {
            $stock->item(array_replace($data, ['price' => 300]));
            $this->fail('Changed payload accepted');
        } catch (ValidationException) {
        }
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '1', 'unit_cost' => 100, 'reason' => 'Opening stock']));
        $sale = new ProductSales($this->actor);
        $customer = (new Operations($this->actor))->customer(['name' => 'Client', 'contact' => '010']);
        $sale->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
        try {
            $sale->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
            $this->fail('Oversale accepted');
        } catch (ValidationException) {
        }
        $this->assertSame(1, DB::table('product_sales')->count());
        $reviewer = User::factory()->create(['roles' => ['reviewer'], 'active' => true]);
        $this->actingAs($reviewer)->postJson('/actions/stock-adjust/'.$item, $this->data(['quantity' => '1', 'direction' => 'in', 'unit_cost' => 100, 'reason' => 'Forbidden']))->assertForbidden();
        $this->assertSame(0, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
    }

    public function test_large_quantity_cost_rounding_stays_integer_and_partial_returns_exhaust_original_cost(): void
    {
        $this->assertSame(50000000000, Inventory::proportional(100000000000, 500000000, 1000000000));
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'ROUND', 'name' => 'Rounding', 'unit' => 'kg', 'kind' => 'retail', 'price' => 101, 'active' => 1]));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '3', 'unit_cost' => 101, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Client', 'contact' => '010']);
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '3']]]));
        $line = (int) DB::table('product_sale_lines')->where('sale_id', $sale)->value('id');
        foreach (['0.333', '0.667', '2'] as $quantity) {
            $sales->returnGoods($sale, $this->data(['line_id' => $line, 'quantity' => $quantity, 'disposition' => 'restock', 'reason' => 'Unused return']));
        }
        $this->assertSame(0, $sales->balance($sale)['charge']);
        $this->assertSame(303, (int) DB::table('stock_items')->where('id', $item)->value('stock_value'));
        $this->assertSame(303, (int) DB::table('product_returns')->where('sale_id', $sale)->sum('cost'));
    }

    public function test_anonymous_sale_payment_is_atomic_and_cash_is_recorded_in_current_session(): void
    {
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'ANON', 'name' => 'Retail', 'unit' => 'piece', 'kind' => 'retail', 'price' => 1000, 'active' => 1]));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 100, 'reason' => 'Opening stock']));
        $sales = new ProductSales($this->actor);
        try {
            $sales->create($this->data(['lines' => [['item_id' => $item, 'quantity' => '1']]]));
            $this->fail('Anonymous debt accepted');
        } catch (ValidationException) {
        }
        $this->assertSame(0, DB::table('product_sales')->count());
        $this->assertSame(2000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $session = (new Operations($this->actor))->openSession(['drawer_id' => 1, 'opening_float' => 0]);
        $sale = $sales->create($this->data(['lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 1000, 'method_id' => 2, 'tendered' => 2000]]));
        $this->assertSame(0, $sales->balance($sale)['due']);
        $this->assertSame(1000, Ledger::expected($session));
        $this->assertSame(1000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
    }

    public function test_purchase_return_creates_supplier_refund_due_and_does_not_invent_money(): void
    {
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'SUP', 'name' => 'Retail', 'unit' => 'piece', 'kind' => 'retail', 'price' => 1000, 'active' => 1]));
        $buy = new Purchasing($this->actor);
        $supplier = $buy->supplier($this->data(['name' => 'Supplier', 'contact' => '010']));
        $purchase = $buy->create($this->data(['supplier_id' => $supplier, 'lines' => [['item_id' => $item, 'quantity' => '2', 'unit_price' => 101]]]));
        $line = (int) DB::table('purchase_lines')->where('purchase_id', $purchase)->value('id');
        $buy->receive($purchase, $this->data(['line_id' => $line, 'quantity' => '2']));
        $payment = $buy->pay($purchase, $this->data(['amount' => 202, 'method_id' => 1, 'external_reference' => 'BANK-2']));
        $buy->returnGoods($purchase, $this->data(['line_id' => $line, 'quantity' => '1', 'reason' => 'Supplier accepted return']));
        $this->assertSame(101, $buy->balance($purchase)['refund_due']);
        $this->assertSame(1, DB::table('commerce_settlements')->count());
        $refund = $this->data(['payment_id' => $payment, 'method_id' => 1, 'amount' => 101, 'external_reference' => 'REF-1', 'reason' => 'Supplier paid refund']);
        $id = $buy->refund($purchase, $refund);
        $this->assertSame($id, $buy->refund($purchase, $refund));
        $this->assertSame(0, $buy->balance($purchase)['refund_due']);
        $this->assertSame(0, DB::table('cash_movements')->count());
    }

    public function test_stock_balances_and_posted_records_are_protected_in_the_database(): void
    {
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'LOCK', 'name' => 'Material', 'unit' => 'litre', 'kind' => 'material', 'price' => 0, 'active' => 1]));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '1', 'unit_cost' => 100, 'reason' => 'Opening stock']));
        foreach (['UPDATE stock_movements SET quantity=2000', 'DELETE FROM stock_movements', 'UPDATE stock_items SET quantity=2000', 'UPDATE stock_items SET unit="kg"'] as $sql) {
            try {
                DB::statement($sql);
                $this->fail('History modification accepted');
            } catch (QueryException) {
            }
        }
        $this->assertSame(1000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
    }

    public function test_employee_material_access_is_limited_to_assigned_service_and_waste_is_final(): void
    {
        $employee = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $employeeId = DB::table('employees')->insertGetId(['user_id' => $employee->id, 'code' => 'E1', 'name' => 'Employee', 'active' => 1]);
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'OWN', 'name' => 'Material', 'unit' => 'litre', 'kind' => 'material', 'price' => 0, 'active' => 1]));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 100, 'reason' => 'Opening stock']));
        $op = new Operations($this->actor);
        $service = $op->service(['code' => 'OWN-S', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $op->draft(['customer_id' => $op->customer(['name' => 'Client', 'contact' => '010']), 'lines' => [['service_id' => $service]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $line = (int) DB::table('order_lines')->where('order_id', $order)->value('id');
        $op->work($line, 'start', ['reason' => 'Manager started work']);
        $workerStock = new Inventory($employee);
        try {
            $workerStock->consume($item, $this->data(['line_id' => $line, 'quantity' => '0.1', 'kind' => 'consumption', 'reason' => 'Unassigned']));
            $this->fail('Other service accepted');
        } catch (ValidationException) {
        }
        $op->assign($line, $employeeId, 'Assigned employee');
        $waste = $workerStock->consume($item, $this->data(['line_id' => $line, 'quantity' => '0.1', 'kind' => 'waste', 'reason' => 'Material spoiled']));
        try {
            $workerStock->returnMaterial($waste, $this->data(['quantity' => '0.1', 'reason' => 'Return waste']));
            $this->fail('Waste returned');
        } catch (ValidationException) {
        }
        $this->assertSame(1900, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $this->actingAs($employee)->postJson('/actions/stock-item', $this->data(['code' => 'DENY', 'name' => 'New', 'unit' => 'piece', 'kind' => 'retail', 'price' => 100, 'active' => 1]))->assertForbidden();
        $this->actingAs($employee)->get('/admin/purchasing')->assertForbidden();
    }

    public function test_product_refund_uses_current_session_and_cannot_exceed_payment_or_switch_method(): void
    {
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'REF', 'name' => 'Retail', 'unit' => 'piece', 'kind' => 'retail', 'price' => 1000, 'active' => 1]));
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 200, 'reason' => 'Opening stock']));
        $op = new Operations($this->actor);
        $customer = $op->customer(['name' => 'Client', 'contact' => '010']);
        $session = $op->openSession(['drawer_id' => 1, 'opening_float' => 0]);
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '2']]]));
        $payment = $sales->collect($sale, $this->data(['amount' => 2000, 'method_id' => 2]));
        try {
            $sales->collect($sale, $this->data(['amount' => 1, 'method_id' => 2]));
            $this->fail('Overpayment accepted');
        } catch (ValidationException) {
        }
        $op->closeSession($session, ['counted' => 2000]);
        $line = (int) DB::table('product_sale_lines')->where('sale_id', $sale)->value('id');
        $sales->returnGoods($sale, $this->data(['line_id' => $line, 'quantity' => '1', 'disposition' => 'discard', 'reason' => 'Damaged product']));
        $this->assertSame(0, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        foreach ([['method_id' => 1, 'external_reference' => 'SWITCH'], ['method_id' => 2]] as $data) {
            try {
                $sales->refund($sale, $this->data($data + ['payment_id' => $payment, 'amount' => 1000, 'reason' => 'Return product']));
                $this->fail('Invalid refund accepted');
            } catch (ValidationException) {
            }
        }
        $current = $op->openSession(['drawer_id' => 1, 'opening_float' => 500]);
        try {
            $sales->refund($sale, $this->data(['payment_id' => $payment, 'method_id' => 2, 'amount' => 1000, 'reason' => 'Return product']));
            $this->fail('Insufficient drawer accepted');
        } catch (ValidationException) {
        }
        $op->movement($current, ['kind' => 'paid_in', 'amount' => 500, 'category' => 'float', 'reason' => 'Actual replenishment', 'request_key' => (string) Str::uuid()]);
        $refund = $this->data(['payment_id' => $payment, 'method_id' => 2, 'amount' => 1000, 'reason' => 'Return product']);
        $id = $sales->refund($sale, $refund);
        $this->assertSame($id, $sales->refund($sale, $refund));
        $movement = DB::table('commerce_settlements')->where('id', $id)->value('movement_id');
        $this->assertSame($current, (int) DB::table('cash_movements')->where('id', $movement)->value('session_id'));
        $this->assertSame(0, Ledger::expected($current));
        $this->assertSame(2000, Ledger::expected($session));
    }

    public function test_inventory_commerce_reporting_respects_historical_cutoff_and_csv_permissions(): void
    {
        Carbon::setTestNow('2026-10-01 12:00:00');
        try {
            $stock = new Inventory($this->actor);
            $item = $stock->item($this->data(['code' => 'HIST', 'name' => '=SUM(A1)', 'unit' => 'piece', 'kind' => 'retail', 'price' => 1000, 'active' => 1]));
            $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 200, 'reason' => 'Opening stock']));
            $op = new Operations($this->actor);
            $customer = $op->customer(['name' => 'Client', 'contact' => '010']);
            $sales = new ProductSales($this->actor);
            $sale = $sales->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
            $sales->collect($sale, $this->data(['amount' => 1000, 'method_id' => 1, 'external_reference' => 'BANK-HIST']));
            Carbon::setTestNow('2026-10-02 12:00:00');
            $line = (int) DB::table('product_sale_lines')->where('sale_id', $sale)->value('id');
            $sales->returnGoods($sale, $this->data(['line_id' => $line, 'quantity' => '1', 'disposition' => 'restock', 'reason' => 'Next day return']));
            $report = CommerceReporting::data('2026-10-01 00:00:00', '2026-10-01 23:59:59');
            $this->assertSame(1000, $report['metrics']['Product value net of returns']);
            $this->assertSame(200, $report['metrics']['Product cost net of returns']);
            $this->assertSame(1000, (int) $report['stock'][0]->quantity);
            $this->assertSame(0, $report['metrics']['Product refunds owed']);
            $nextDay = CommerceReporting::data('2026-10-02 00:00:00', '2026-10-02 23:59:59');
            $this->assertSame(-1000, $nextDay['metrics']['Product value net of returns']);
            $this->actingAs($this->actor)->get('/admin/reports?from=2026-10-02&to=2026-10-02')->assertOk()->assertSee('-10.00');
            $csv = $this->actingAs($this->actor)->get('/commerce/export?from=2026-10-01&to=2026-10-01')->assertOk()->streamedContent();
            $this->assertStringContainsString("'=SUM(A1)", $csv);
            $cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
            $this->actingAs($cashier)->get('/commerce/export')->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_currency_and_method_classification_cannot_reinterpret_stock_or_posted_money(): void
    {
        $stock = new Inventory($this->actor);
        $item = $stock->item($this->data(['code' => 'CUR', 'name' => 'Retail', 'unit' => 'piece', 'kind' => 'retail', 'price' => 1000, 'active' => 1]));
        $admin = new Administration($this->actor);
        try {
            $admin->settings(['organization' => 'Test', 'currency' => 'USD', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
            $this->fail('Currency changed after stock pricing');
        } catch (ValidationException) {
        }
        $stock->adjust($item, $this->data(['direction' => 'in', 'quantity' => '1', 'unit_cost' => 100, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Client', 'contact' => '010']);
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
        $sales->collect($sale, $this->data(['amount' => 1000, 'method_id' => 1, 'external_reference' => 'BANK-CUR']));
        try {
            $admin->master('payment_methods', ['code' => 'BANK', 'name' => 'Bank', 'kind' => 'cash', 'reference_required' => 0, 'active' => 1], 1);
            $this->fail('Posted method reclassified');
        } catch (ValidationException) {
        }
        $this->assertSame('noncash', DB::table('payment_methods')->where('id', 1)->value('kind'));
    }

    public function test_catalog_changes_preserve_sale_snapshots_and_retirement_prevents_new_sales(): void
    {
        $inventory = new Inventory($this->actor);
        $item = $inventory->item($this->data(['code' => 'SNAP', 'name' => 'Original product', 'kind' => 'retail', 'unit' => 'piece', 'price' => 1000, 'active' => 1]));
        $inventory->adjust($item, $this->data(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 100, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Buyer', 'contact' => '010']);
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
        $inventory->item($this->data(['code' => 'SNAP', 'name' => 'Retired renamed product', 'kind' => 'retail', 'unit' => 'piece', 'price' => 2000, 'active' => 0]), $item);
        $line = DB::table('product_sale_lines')->where('sale_id', $sale)->first();
        $this->assertSame('Original product', $line->name);
        $this->assertSame(1000, $line->unit_price);
        $this->assertSame(1000, $sales->balance($sale)['charge']);
        try {
            $sales->create($this->data(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
            $this->fail('Inactive product sold');
        } catch (ValidationException) {
        }
        $this->assertSame(1, DB::table('product_sales')->count());
        $this->actingAs($this->actor)->get('/commerce/print/sale/'.$sale)->assertOk()->assertSee('Original product')->assertDontSee('Retired renamed product');
        try {
            $inventory->item($this->data(['code' => 'SNAP', 'name' => 'Changed unit', 'kind' => 'retail', 'unit' => 'kg', 'price' => 2000, 'active' => 0]), $item);
            $this->fail('Stock unit changed');
        } catch (ValidationException) {
        }
        $this->assertSame('piece', DB::table('stock_items')->where('id', $item)->value('unit'));
    }
}
