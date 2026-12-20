<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Inventory;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Feature tests: simplified commerce flows - atomic batch delivery, partial named checkout, refund method derivation and stale stock-count rejection.
 */
class CommerceSimplificationTest extends TestCase
{
    use DatabaseMigrations;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($this->actor))->settings(['organization' => 'Flow test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
    }

    private function keyed(array $data): array
    {
        return $data + ['request_key' => (string) Str::uuid()];
    }

    private function item(string $code, string $kind = 'retail'): int
    {
        return (new Inventory($this->actor))->item($this->keyed(['code' => $code, 'name' => $code, 'kind' => $kind, 'unit' => 'piece', 'price' => 1000, 'active' => 1]));
    }

    public function test_batch_delivery_is_atomic_and_replays_without_receiving_twice(): void
    {
        $items = [$this->item('A'), $this->item('B')];
        $buy = new Purchasing($this->actor);
        $supplier = $buy->supplier($this->keyed(['name' => 'Supplier', 'contact' => '010']));
        $purchase = $buy->create($this->keyed(['supplier_id' => $supplier, 'lines' => array_map(fn (int $id): array => ['item_id' => $id, 'quantity' => '2', 'unit_price' => 300], $items)]));
        $lines = DB::table('purchase_lines')->where('purchase_id', $purchase)->pluck('id');
        $input = $this->keyed(['lines' => [['line_id' => $lines[0], 'quantity' => '1'], ['line_id' => $lines[1], 'quantity' => '3']]]);
        try {
            $buy->receive($purchase, $input);
            $this->fail('Excess receipt must reject the entire delivery');
        } catch (ValidationException) {
            $this->assertSame(0, DB::table('purchase_receipts')->count());
            $this->assertSame(0, (int) DB::table('stock_items')->sum('quantity'));
        }
        $input['lines'][1]['quantity'] = '2';
        $receipt = $buy->receive($purchase, $input);
        $this->assertSame($receipt, $buy->receive($purchase, $input));
        $this->assertSame(2, DB::table('purchase_receipts')->count());
        $this->assertSame(3000, (int) DB::table('stock_items')->sum('quantity'));
        $this->assertSame(900, $buy->balance($purchase)['due']);
        $this->assertSame(0, DB::table('commerce_settlements')->count());
    }

    public function test_named_checkout_can_collect_a_partial_amount_atomically(): void
    {
        $item = $this->item('P');
        (new Inventory($this->actor))->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Buyer', 'contact' => '010']);
        $input = $this->keyed(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 400, 'method_id' => 1, 'external_reference' => 'PARTIAL']]);
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($input);
        $this->assertSame(600, $sales->balance($sale)['due']);
        $this->assertSame($sale, $sales->create($input));
        $this->assertSame(1, DB::table('commerce_settlements')->count());
        unset($input['customer_id']);
        $input['request_key'] = (string) Str::uuid();
        try {
            $sales->create($input);
            $this->fail('Walk-in debt must roll back');
        } catch (ValidationException) {
            $this->assertSame(1, DB::table('product_sales')->count());
            $this->assertSame(1000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        }
    }

    public function test_refund_derives_original_method_without_allowing_another_method(): void
    {
        $item = $this->item('REF');
        (new Inventory($this->actor))->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '1', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($this->keyed(['lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'SALE']]));
        $payment = DB::table('commerce_settlements')->value('id');
        $sales->returnGoods($sale, $this->keyed(['line_id' => DB::table('product_sale_lines')->value('id'), 'quantity' => '1', 'disposition' => 'restock', 'reason' => 'Unused product']));
        $refund = $sales->refund($sale, $this->keyed(['payment_id' => $payment, 'amount' => 1000, 'external_reference' => 'REFUND', 'reason' => 'Actual refund']));
        $this->assertSame(1, DB::table('commerce_settlements')->where('id', $refund)->value('method_id'));
        $this->assertSame(0, $sales->balance($sale)['refund_due']);
    }

    public function test_counted_stock_rejects_stale_counts_and_records_only_the_difference(): void
    {
        $item = $this->item('COUNT');
        $stock = new Inventory($this->actor);
        $stock->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '3', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $stock->adjust($item, $this->keyed(['counted_quantity' => '2.5', 'expected_quantity' => '3', 'reason' => 'Physical count']));
        $this->assertSame(2500, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        $this->assertSame(-500, (int) DB::table('stock_movements')->orderByDesc('id')->value('quantity'));
        try {
            $stock->adjust($item, $this->keyed(['counted_quantity' => '2', 'expected_quantity' => '3', 'reason' => 'Stale count']));
            $this->fail('Stock changed since the count started');
        } catch (ValidationException) {
            $this->assertSame(2500, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        }
    }

    public function test_material_batch_uses_service_context_and_rolls_back_all_rows_on_failure(): void
    {
        $items = [$this->item('M1', 'material'), $this->item('M2', 'material')];
        $stock = new Inventory($this->actor);
        foreach ($items as $item) {
            $stock->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        }
        $op = new Operations($this->actor);
        $service = $op->service(['code' => 'S', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $op->draft(['customer_id' => $op->customer(['name' => 'Client', 'contact' => '010']), 'lines' => [['service_id' => $service]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $line = (int) DB::table('order_lines')->value('id');
        $op->work($line, 'start', ['reason' => 'Manager started work']);
        $input = $this->keyed(['lines' => [['item_id' => $items[0], 'quantity' => '0.5', 'kind' => 'consumption'], ['item_id' => $items[1], 'quantity' => '3', 'kind' => 'waste']], 'reason' => 'Materials for this service']);
        try {
            $stock->consumeMany($line, $input);
            $this->fail('Insufficient material must roll back all rows');
        } catch (ValidationException) {
            $this->assertSame(4000, (int) DB::table('stock_items')->sum('quantity'));
        }
        $input['lines'][1]['quantity'] = '0.2';
        $movement = $stock->consumeMany($line, $input);
        $this->assertSame($movement, $stock->consumeMany($line, $input));
        $this->assertSame(3300, (int) DB::table('stock_items')->sum('quantity'));
        $this->assertSame(2, DB::table('stock_movements')->where('service_line_id', $line)->count());
    }

    public function test_multiple_product_returns_are_atomic_and_do_not_fabricate_refunds(): void
    {
        $stock = new Inventory($this->actor);
        $items = [$this->item('RETURN-A'), $this->item('RETURN-B')];
        foreach ($items as $item) {
            $stock->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '1', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        }
        $sales = new ProductSales($this->actor);
        $sale = $sales->create($this->keyed(['lines' => array_map(fn (int $id): array => ['item_id' => $id, 'quantity' => '1'], $items), 'checkout' => ['amount' => 2000, 'method_id' => 1, 'external_reference' => 'SALE']]));
        $lines = DB::table('product_sale_lines')->pluck('id');
        $input = $this->keyed(['lines' => [['line_id' => $lines[0], 'quantity' => '0.5', 'disposition' => 'restock'], ['line_id' => $lines[1], 'quantity' => '2', 'disposition' => 'discard']], 'reason' => 'Customer return']);
        try {
            $sales->returnGoods($sale, $input);
            $this->fail('One invalid return must roll back every selected line');
        } catch (ValidationException) {
            $this->assertSame(0, DB::table('product_returns')->count());
        }
        $input['lines'][1]['quantity'] = '1';
        $result = $sales->returnGoods($sale, $input);
        $this->assertSame($result, $sales->returnGoods($sale, $input));
        $this->assertSame(2, DB::table('product_returns')->count());
        $this->assertSame(1500, $sales->balance($sale)['refund_due']);
        $this->assertSame(500, (int) DB::table('stock_items')->sum('quantity'));
        $this->assertSame(1, DB::table('commerce_settlements')->count());
    }

    public function test_supplier_batch_returns_reduce_goods_obligation_without_making_a_refund(): void
    {
        $items = [$this->item('SUP-A'), $this->item('SUP-B')];
        $buy = new Purchasing($this->actor);
        $supplier = $buy->supplier($this->keyed(['name' => 'Supplier', 'contact' => '010']));
        $purchase = $buy->create($this->keyed(['supplier_id' => $supplier, 'lines' => array_map(fn (int $id): array => ['item_id' => $id, 'quantity' => '2', 'unit_price' => 300], $items)]));
        $lines = DB::table('purchase_lines')->pluck('id');
        $buy->receive($purchase, $this->keyed(['lines' => [['line_id' => $lines[0], 'quantity' => '2'], ['line_id' => $lines[1], 'quantity' => '2']]]));
        $buy->pay($purchase, $this->keyed(['amount' => 1200, 'method_id' => 1, 'external_reference' => 'SUPPLIER']));
        $input = $this->keyed(['lines' => [['line_id' => $lines[0], 'quantity' => '1'], ['line_id' => $lines[1], 'quantity' => '1']], 'reason' => 'Supplier accepted return']);
        $result = $buy->returnGoods($purchase, $input);
        $this->assertSame($result, $buy->returnGoods($purchase, $input));
        $this->assertSame(600, $buy->balance($purchase)['refund_due']);
        $this->assertSame(2000, (int) DB::table('stock_items')->sum('quantity'));
        $this->assertSame(1, DB::table('commerce_settlements')->count());
    }

    public function test_material_batches_cannot_change_service_context_or_bypass_employee_scope(): void
    {
        $worker = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $employee = DB::table('employees')->insertGetId(['user_id' => $worker->id, 'code' => 'WORKER', 'name' => 'Worker', 'active' => 1]);
        $item = $this->item('SCOPED', 'material');
        $stock = new Inventory($this->actor);
        $stock->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $op = new Operations($this->actor);
        $service = $op->service(['code' => 'SCOPE', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $op->draft(['customer_id' => $op->customer(['name' => 'Client', 'contact' => '010']), 'lines' => [['service_id' => $service, 'employee_id' => $employee], ['service_id' => $service]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $lines = DB::table('order_lines')->orderBy('id')->pluck('id');
        foreach ($lines as $line) {
            $op->work($line, 'start', ['reason' => 'Manager started service']);
        }
        $input = $this->keyed(['lines' => [['item_id' => $item, 'line_id' => $lines[1], 'quantity' => '0.5', 'kind' => 'consumption']], 'reason' => 'Actual service materials']);
        $movement = (new Inventory($worker))->consumeMany($lines[0], $input);
        $this->assertSame($lines[0], DB::table('stock_movements')->where('id', $movement)->value('service_line_id'));
        $this->actingAs($worker)->postJson('/actions/materials/'.$lines[1], $this->keyed(['lines' => [['item_id' => $item, 'quantity' => '0.2', 'kind' => 'waste']], 'reason' => 'Other employee service']))->assertUnprocessable();
        $cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        $this->actingAs($cashier)->postJson('/actions/materials/'.$lines[0], $input)->assertForbidden();
        $this->assertSame(1500, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
    }

    public function test_outstanding_material_returns_are_not_hidden_by_movement_pagination(): void
    {
        $item = $this->item('OLD-MATERIAL', 'material');
        $stock = new Inventory($this->actor);
        $stock->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $op = new Operations($this->actor);
        $service = $op->service(['code' => 'OLD-S', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $op->draft(['customer_id' => $op->customer(['name' => 'Client', 'contact' => '010']), 'lines' => [['service_id' => $service]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $line = (int) DB::table('order_lines')->value('id');
        $op->work($line, 'start', ['reason' => 'Manager started work']);
        $movement = $stock->consume($item, $this->keyed(['line_id' => $line, 'quantity' => '0.5', 'kind' => 'consumption', 'reason' => 'Actual use']));
        for ($index = 0; $index < 51; $index++) {
            $stock->consume($item, $this->keyed(['line_id' => $line, 'quantity' => '0.001', 'kind' => 'waste', 'reason' => 'Actual waste']));
        }
        $this->actingAs($this->actor)->get('/admin/inventory')->assertOk()->assertSee('/actions/material-return/'.$movement, false);
        $stock->returnMaterial($movement, $this->keyed(['quantity' => '0.5', 'reason' => 'Unused returned']));
        $this->get('/admin/inventory')->assertOk()->assertDontSee('/actions/material-return/'.$movement, false);
    }

    public function test_attention_filters_separate_customer_debt_from_refunds(): void
    {
        $item = $this->item('FILTER');
        (new Inventory($this->actor))->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Buyer', 'contact' => '010']);
        $sales = new ProductSales($this->actor);
        $debt = $sales->create($this->keyed(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']]]));
        $paid = $sales->create($this->keyed(['lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'PAID']]));
        $sales->returnGoods($paid, $this->keyed(['line_id' => DB::table('product_sale_lines')->where('sale_id', $paid)->value('id'), 'quantity' => '0.5', 'disposition' => 'restock', 'reason' => 'Customer return']));
        $debtRef = DB::table('product_sales')->where('id', $debt)->value('reference');
        $paidRef = DB::table('product_sales')->where('id', $paid)->value('reference');
        $this->actingAs($this->actor)->get('/admin/product-sales?status=due')->assertOk()->assertSee($debtRef)->assertDontSee($paidRef);
        $this->get('/admin/product-sales?status=refund_due')->assertOk()->assertSee($paidRef)->assertDontSee($debtRef);
        $cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        $this->actingAs($cashier)->get('/admin/product-sales')->assertOk();
    }

    public function test_full_payment_mode_cannot_silently_create_debt_when_catalog_price_changes(): void
    {
        $item = $this->item('PRICE');
        (new Inventory($this->actor))->adjust($item, $this->keyed(['direction' => 'in', 'quantity' => '2', 'unit_cost' => 300, 'reason' => 'Opening stock']));
        $customer = (new Operations($this->actor))->customer(['name' => 'Buyer', 'contact' => '010']);
        $this->actingAs($this->actor)->postJson('/actions/product-sale', $this->keyed(['collect_now' => '1', 'customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 900, 'method_id' => 1, 'external_reference' => 'OLD-PRICE']]))->assertUnprocessable();
        $this->assertSame(0, DB::table('product_sales')->count());
        $this->postJson('/actions/product-sale', $this->keyed(['collect_now' => '2', 'customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['amount' => 900, 'method_id' => 1, 'external_reference' => 'PARTIAL']]))->assertOk();
        $this->assertSame(1, DB::table('product_sales')->count());
    }
}
