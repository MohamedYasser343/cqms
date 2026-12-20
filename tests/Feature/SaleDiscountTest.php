<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\DailyOperations;
use App\Domain\Inventory;
use App\Domain\Ledger;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\SaleDiscount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Feature tests: fixed and percent discounts - integer allocation, net cash collection, refunds of net only, role limits and rollback on invalid input.
 */
class SaleDiscountTest extends TestCase
{
    use DatabaseMigrations;

    private User $manager;

    private User $cashier;

    private int $service;

    private int $item;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['roles' => ['manager'], 'active' => true]);
        $this->cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($admin))->settings(['organization' => 'Discount test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'CASH', 'name' => 'Cash', 'kind' => 'cash', 'active' => 1]);
        DB::table('drawers')->insert(['code' => 'MAIN', 'name' => 'Main', 'active' => 1]);
        $operations = new Operations($this->manager);
        $this->service = $operations->service(['code' => 'PRINT', 'name' => 'Printing', 'price' => 1000, 'policy' => 'after', 'active' => 1]);
        $this->customer = $operations->customer(['name' => 'Buyer', 'contact' => '010']);
        $inventory = new Inventory($this->manager);
        $this->item = $inventory->item($this->keyed(['code' => 'PAPER', 'name' => 'Paper', 'kind' => 'both', 'unit' => 'piece', 'price' => 1000, 'active' => 1]));
        $inventory->adjust($this->item, $this->keyed(['direction' => 'in', 'quantity' => '20', 'unit_cost' => 300, 'reason' => 'Opening stock']));
    }

    private function keyed(array $data): array
    {
        return $data + ['request_key' => (string) Str::uuid()];
    }

    public function test_integer_allocations_reconcile_at_large_values_and_round_percent_half_up(): void
    {
        $discount = SaleDiscount::calculate([33333333333, 33333333333, 33333333334], ['kind' => 'fixed', 'amount' => 99999999999]);
        $this->assertSame(100000000000, $discount['subtotal']);
        $this->assertSame(99999999999, array_sum($discount['allocations']));
        $this->assertSame(1, $discount['total']);
        $this->assertSame([33333333332, 33333333333, 33333333334], $discount['allocations']);
        $this->assertSame(1, SaleDiscount::calculate([1], ['kind' => 'percent', 'percent' => '50'])['discount_amount']);
        $this->assertSame(10500000000, SaleDiscount::calculate([100000000000], ['kind' => 'percent', 'percent' => '10.5'])['discount_amount']);
        $this->assertSame([0, 2, 1], SaleDiscount::calculate([0, 2, 1], ['kind' => 'percent', 'percent' => '100'])['allocations']);
    }

    public function test_cashier_can_apply_fixed_service_discount_collect_net_cash_and_retry_once(): void
    {
        $data = $this->keyed(['collect_now' => '1', 'lines' => [['service_id' => $this->service], ['service_id' => $this->service]], 'discount' => ['kind' => 'fixed', 'amount' => 301], 'checkout' => ['method_id' => 1, 'tendered' => 2000, 'opening_float' => 0]]);
        $daily = new DailyOperations($this->cashier);

        $order = $daily->serviceOrder($data);

        $this->assertSame($order, $daily->serviceOrder($data));
        $this->assertDatabaseHas('orders', ['id' => $order, 'discount_kind' => 'fixed', 'discount_value' => 301, 'discount_amount' => 301]);
        $this->assertSame([850, 849], DB::table('order_lines')->where('order_id', $order)->orderBy('id')->pluck('quoted')->all());
        $this->assertSame([150, 151], DB::table('order_lines')->where('order_id', $order)->orderBy('id')->pluck('discount_amount')->all());
        $this->assertDatabaseHas('payments', ['order_id' => $order, 'amount' => 1699, 'change' => 301]);
        $this->assertSame(1699, Ledger::expected((int) DB::table('cash_sessions')->value('id')));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $event = DB::table('audit_events')->where('action', 'discount.applied')->first();
        $this->assertSame($this->cashier->id, $event->actor_id);
        $this->assertSame('orders', $event->entity_type);
        $this->assertSame(['subtotal' => 2000, 'discount_kind' => 'fixed', 'discount_value' => 301, 'discount_amount' => 301, 'total' => 1699, 'currency' => 'EGP', 'precision' => 2], json_decode($event->after_json, true));
    }

    public function test_manager_can_apply_percent_service_discount_with_partial_net_payment(): void
    {
        $order = (new DailyOperations($this->manager))->serviceOrder($this->keyed(['customer_id' => $this->customer, 'collect_now' => '2', 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'percent', 'percent' => '10.5'], 'checkout' => ['amount' => 400, 'method_id' => 1, 'opening_float' => 0]]));

        $this->assertDatabaseHas('orders', ['id' => $order, 'discount_value' => 1050, 'discount_amount' => 105]);
        $this->assertDatabaseHas('order_lines', ['order_id' => $order, 'quoted' => 895, 'discount_amount' => 105]);
        $this->assertDatabaseHas('payments', ['order_id' => $order, 'amount' => 400]);
    }

    public function test_cashier_product_discount_preserves_original_price_stock_cost_and_refunds_net(): void
    {
        $input = $this->keyed(['lines' => [['item_id' => $this->item, 'quantity' => '2']], 'discount' => ['kind' => 'percent', 'percent' => '25'], 'checkout' => ['full' => true, 'amount' => 1500, 'method_id' => 1, 'tendered' => 2000, 'opening_float' => 0]]);
        $sales = new ProductSales($this->cashier);
        $sale = $sales->create($input);

        $this->assertSame($sale, $sales->create($input));
        $this->assertDatabaseHas('product_sales', ['id' => $sale, 'discount_kind' => 'percent', 'discount_value' => 2500, 'discount_amount' => 500]);
        $this->assertDatabaseHas('product_sale_lines', ['sale_id' => $sale, 'unit_price' => 1000, 'amount' => 1500, 'discount_amount' => 500, 'cost' => 600]);
        $this->assertDatabaseHas('commerce_settlements', ['document_id' => $sale, 'amount' => 1500, 'change' => 500]);
        $this->assertSame(0, $sales->balance($sale)['due']);
        $line = (int) DB::table('product_sale_lines')->where('sale_id', $sale)->value('id');
        (new ProductSales($this->manager))->returnGoods($sale, $this->keyed(['line_id' => $line, 'quantity' => '1', 'disposition' => 'restock', 'reason' => 'Customer return']));
        $this->assertSame(750, $sales->balance($sale)['refund_due']);
        $payment = (int) DB::table('commerce_settlements')->value('id');
        $sales->refund($sale, $this->keyed(['amount' => 750, 'payment_id' => $payment, 'reason' => 'Return refund']));
        $this->assertSame(0, $sales->balance($sale)['refund_due']);
        $this->assertSame(750, Ledger::expected((int) DB::table('cash_sessions')->value('id')));
        $this->assertDatabaseCount('product_sales', 1);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'discount.applied')->count());
    }

    public function test_named_product_sale_can_take_partial_cash_after_fixed_discount(): void
    {
        $sale = (new ProductSales($this->manager))->create($this->keyed(['customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'fixed', 'amount' => 300], 'checkout' => ['amount' => 200, 'method_id' => 1, 'opening_float' => 0]]));

        $this->assertSame(500, (new ProductSales($this->manager))->balance($sale)['due']);
        $this->assertDatabaseHas('product_sale_lines', ['sale_id' => $sale, 'amount' => 700, 'discount_amount' => 300]);
    }

    public function test_full_product_checkout_must_match_net_and_never_rewrites_actual_payment(): void
    {
        foreach ([null, $this->customer] as $customer) {
            try {
                (new ProductSales($this->cashier))->create($this->keyed(['customer_id' => $customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'fixed', 'amount' => 300], 'checkout' => ['full' => true, 'amount' => 1000, 'method_id' => 1, 'opening_float' => 0]]));
                $this->fail('Full checkout must match the actual discounted payment');
            } catch (ValidationException) {
                $this->assertDatabaseCount('product_sales', 0);
                $this->assertDatabaseCount('commerce_settlements', 0);
                $this->assertDatabaseCount('cash_sessions', 0);
                $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 20000, 'stock_value' => 6000]);
            }
        }
    }

    public function test_service_cancellation_and_refund_return_only_the_net_payment(): void
    {
        $order = (new DailyOperations($this->cashier))->serviceOrder($this->keyed(['customer_id' => $this->customer, 'collect_now' => '1', 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'percent', 'percent' => '25'], 'checkout' => ['method_id' => 1, 'opening_float' => 0]]));
        $operations = new Operations($this->manager);
        $line = (int) DB::table('order_lines')->where('order_id', $order)->value('id');
        $allocation = (int) DB::table('payment_allocations')->value('id');

        $operations->credit($line, ['reason' => 'Customer cancellation'], true);
        $this->assertSame(750, Ledger::order($order)['refund_due']);
        $request = $operations->requestRefund($order, ['amount' => 750, 'method_id' => 1, 'reason' => 'Cancellation refund', 'allocations' => [$allocation => 750]]);
        $operations->reviewRefund($request, 'approve', ['reason' => 'Reviewed refund']);
        (new Operations($this->cashier))->disburse($request, $this->keyed([]));

        $this->assertDatabaseHas('refunds', ['request_id' => $request, 'amount' => 750]);
        $this->assertSame(0, Ledger::order($order)['retained']);
        $this->assertSame(0, Ledger::expected((int) DB::table('cash_sessions')->value('id')));
    }

    public function test_duplicate_product_lines_keep_stock_costs_and_discount_totals_exact(): void
    {
        $sale = (new ProductSales($this->cashier))->create($this->keyed(['customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1'], ['item_id' => $this->item, 'quantity' => '2']], 'discount' => ['kind' => 'fixed', 'amount' => 1000]]));

        $this->assertSame([333, 667], DB::table('product_sale_lines')->where('sale_id', $sale)->orderBy('id')->pluck('discount_amount')->all());
        $this->assertSame(2000, (new ProductSales($this->cashier))->balance($sale)['charge']);
        $this->assertSame(900, (int) DB::table('product_sale_lines')->where('sale_id', $sale)->sum('cost'));
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 17000, 'stock_value' => 5100]);
    }

    public function test_partial_payment_cannot_exceed_zero_net_after_full_discount(): void
    {
        foreach (['service', 'product'] as $type) {
            try {
                if ($type === 'service') {
                    (new DailyOperations($this->cashier))->serviceOrder($this->keyed(['customer_id' => $this->customer, 'collect_now' => '2', 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'fixed', 'amount' => 1000], 'checkout' => ['amount' => 1, 'method_id' => 1]]));
                } else {
                    (new ProductSales($this->cashier))->create($this->keyed(['customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'fixed', 'amount' => 1000], 'checkout' => ['amount' => 1, 'method_id' => 1]]));
                }
                $this->fail('A zero net sale cannot collect a partial payment');
            } catch (ValidationException) {
                $this->assertDatabaseCount('orders', 0);
                $this->assertDatabaseCount('product_sales', 0);
                $this->assertDatabaseCount('cash_sessions', 0);
            }
        }
    }

    public function test_zero_net_http_sales_allow_omitted_checkout_without_a_customer_or_drawer(): void
    {
        foreach (['0', '1', '2'] as $collect) {
            $this->actingAs($this->cashier)->postJson('/actions/service-order', $this->keyed(['collect_now' => $collect, 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'percent', 'percent' => '100']]))->assertOk();
            $this->postJson('/actions/product-sale', $this->keyed(['collect_now' => $collect, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'percent', 'percent' => '100']]))->assertOk();
        }

        $this->assertDatabaseCount('orders', 3);
        $this->assertDatabaseCount('product_sales', 3);
        $this->assertSame(0, (int) DB::table('order_lines')->sum('quoted'));
        $this->assertSame(0, (int) DB::table('product_sale_lines')->sum('amount'));
        $this->assertSame(0, DB::table('orders')->whereNotNull('customer_id')->count());
        $this->assertSame(0, DB::table('product_sales')->whereNotNull('customer_id')->count());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('commerce_settlements', 0);
        $this->assertDatabaseCount('cash_sessions', 0);
    }

    public function test_zero_net_http_partial_sales_preserve_a_supplied_customer(): void
    {
        $this->actingAs($this->cashier)->postJson('/actions/service-order', $this->keyed(['collect_now' => '2', 'customer_id' => $this->customer, 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'percent', 'percent' => '100']]))->assertOk();
        $this->postJson('/actions/product-sale', $this->keyed(['collect_now' => '2', 'customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'percent', 'percent' => '100']]))->assertOk();

        $this->assertDatabaseHas('orders', ['customer_id' => $this->customer, 'discount_amount' => 1000]);
        $this->assertDatabaseHas('product_sales', ['customer_id' => $this->customer, 'discount_amount' => 1000]);
        $this->assertDatabaseCount('cash_sessions', 0);
    }

    public function test_zero_net_http_sales_reject_supplied_positive_payment_even_in_full_mode(): void
    {
        foreach (['1', '2'] as $collect) {
            $this->actingAs($this->cashier)->postJson('/actions/service-order', $this->keyed(['collect_now' => $collect, 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'percent', 'percent' => '100'], 'checkout' => ['amount' => 1]]))->assertUnprocessable();
            $this->postJson('/actions/product-sale', $this->keyed(['collect_now' => $collect, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'percent', 'percent' => '100'], 'checkout' => ['amount' => 1]]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('product_sales', 0);
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 20000]);
    }

    public function test_full_discount_allows_anonymous_zero_payment_without_opening_drawer(): void
    {
        $order = (new DailyOperations($this->cashier))->serviceOrder($this->keyed(['collect_now' => '1', 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'percent', 'percent' => '100']]));
        $sale = (new ProductSales($this->cashier))->create($this->keyed(['lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'fixed', 'amount' => 1000]]));

        $this->assertDatabaseHas('order_lines', ['order_id' => $order, 'quoted' => 0, 'discount_amount' => 1000]);
        $this->assertSame(0, (new ProductSales($this->cashier))->balance($sale)['charge']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('commerce_settlements', 0);
        $this->assertDatabaseCount('cash_sessions', 0);
    }

    public function test_invalid_discounts_roll_back_all_documents_and_inventory(): void
    {
        $stock = DB::table('stock_items')->get()->toJson();
        $auditCount = DB::table('audit_events')->count();
        foreach ([['kind' => 'fixed', 'amount' => -1], ['kind' => 'fixed', 'amount' => 1001], ['kind' => 'percent', 'percent' => '100.01'], ['kind' => 'percent', 'percent' => '-1'], ['kind' => 'other', 'amount' => 1]] as $discount) {
            foreach (['service', 'product'] as $type) {
                try {
                    if ($type === 'service') {
                        (new DailyOperations($this->cashier))->serviceOrder($this->keyed(['collect_now' => '0', 'customer_id' => $this->customer, 'lines' => [['service_id' => $this->service]], 'discount' => $discount]));
                    } else {
                        (new ProductSales($this->cashier))->create($this->keyed(['customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => $discount]));
                    }
                    $this->fail('Invalid discount must fail');
                } catch (ValidationException) {
                    $this->assertDatabaseCount('orders', 0);
                    $this->assertDatabaseCount('product_sales', 0);
                    $this->assertDatabaseCount('commerce_requests', 2);
                    $this->assertSame($auditCount, DB::table('audit_events')->count());
                    $this->assertSame($stock, DB::table('stock_items')->get()->toJson());
                }
            }
        }
    }

    public function test_employee_cannot_discount_or_create_sales(): void
    {
        $employee = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        foreach (['service', 'product'] as $type) {
            try {
                if ($type === 'service') {
                    (new DailyOperations($employee))->serviceOrder($this->keyed(['collect_now' => '1', 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'fixed', 'amount' => 100]]));
                } else {
                    (new ProductSales($employee))->create($this->keyed(['customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1']], 'discount' => ['kind' => 'fixed', 'amount' => 100]]));
                }
                $this->fail('Employee must not create a discounted sale');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('product_sales', 0);
    }

    public function test_service_discount_metadata_is_immutable_after_issue(): void
    {
        $order = (new DailyOperations($this->manager))->serviceOrder($this->keyed(['collect_now' => '0', 'customer_id' => $this->customer, 'lines' => [['service_id' => $this->service]], 'discount' => ['kind' => 'fixed', 'amount' => 100]]));
        foreach (['orders', 'order_lines'] as $table) {
            try {
                DB::table($table)->where($table === 'orders' ? 'id' : 'order_id', $order)->update(['discount_amount' => 0]);
                $this->fail('Issued discount snapshot must be immutable');
            } catch (QueryException) {
                $this->assertDatabaseHas($table, [$table === 'orders' ? 'id' : 'order_id' => $order, 'discount_amount' => 100]);
            }
        }
    }

    public function test_cashier_discounts_do_not_grant_price_override_permissions(): void
    {
        $this->expectException(HttpException::class);
        (new ProductSales($this->cashier))->create($this->keyed(['customer_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'quantity' => '1', 'unit_price' => 500]], 'discount' => ['kind' => 'fixed', 'amount' => 100], 'reason' => 'Override attempt']));
    }
}
