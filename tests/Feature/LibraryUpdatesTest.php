<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Attendance;
use App\Domain\Inventory;
use App\Domain\Ledger;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests: custom service creation is atomic and retry-safe, failed checkout leaves no records, and supplier payments do not touch drawers.
 */
class LibraryUpdatesTest extends TestCase
{
    use DatabaseMigrations;

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['roles' => ['manager'], 'active' => true]);
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($admin))->settings(['organization' => 'مكتبة كوين', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        $this->cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        DB::table('employees')->insert(['user_id' => $this->cashier->id, 'code' => 'AGENT', 'name' => 'Library agent']);
        DB::table('payment_methods')->insert(['code' => 'CASH', 'name' => 'Cash', 'kind' => 'cash']);
        $this->actingAs($this->cashier)->withSession(['locale' => 'en']);
    }

    private function serviceData(): array
    {
        return ['lines' => [['service_id' => 'other', 'custom_name' => 'Custom binding', 'money__custom_price' => '12.50']], 'collect_now' => '0', 'customer' => ['name' => 'Loyal customer', 'contact' => '010123'], 'request_key' => (string) Str::uuid()];
    }

    public function test_agent_can_create_a_new_service_and_price_atomically_and_retries_do_not_duplicate_it(): void
    {
        $data = $this->serviceData();
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $this->postJson('/actions/service-order', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('services', 1);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseHas('order_lines', ['order_id' => $id, 'name' => 'Custom binding', 'quoted' => 1250]);
        $this->assertDatabaseHas('audit_events', ['action' => 'service.custom_created', 'actor_id' => $this->cashier->id]);
        $this->get('/admin/orders')->assertOk()->assertSee('Custom binding')->assertSee('Other service');
        $line = DB::table('order_lines')->first();
        $this->postJson('/actions/service-order', array_replace($data, ['request_key' => (string) Str::uuid(), 'lines' => [['service_id' => $line->service_id, 'quoted' => 1]]]))->assertForbidden();
    }

    public function test_invalid_custom_service_or_failed_checkout_leaves_no_catalog_customer_or_order_records(): void
    {
        foreach (['', '0', '-1', 'abc'] as $price) {
            $data = $this->serviceData();
            $data['lines'][0]['money__custom_price'] = $price;
            $this->postJson('/actions/service-order', $data)->assertUnprocessable();
        }
        $data = $this->serviceData();
        $data['collect_now'] = '1';
        $data['checkout'] = ['method_id' => 1];
        $this->postJson('/actions/service-order', $data)->assertUnprocessable();
        $this->assertDatabaseCount('services', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('customers', 0);
        $this->cashier->update(['roles' => ['employee']]);
        $this->postJson('/actions/service-order', $this->serviceData())->assertForbidden();
    }

    public function test_supplier_cash_payment_and_refund_leave_an_existing_drawer_unchanged(): void
    {
        $drawer = DB::table('drawers')->insertGetId(['code' => 'MAIN', 'name' => 'Main drawer']);
        $session = (new Operations($this->cashier))->openSession(['drawer_id' => $drawer, 'opening_float' => 100]);
        $stock = new Inventory($this->manager);
        $item = $stock->item(['code' => 'BOOK', 'name' => 'Book', 'kind' => 'retail', 'unit' => 'piece', 'price' => 1000, 'active' => 1, 'request_key' => (string) Str::uuid()]);
        $purchase = new Purchasing($this->cashier);
        $supplier = $purchase->supplier(['name' => 'Supplier', 'contact' => '010', 'request_key' => (string) Str::uuid()]);
        $id = $this->postJson('/actions/quick-purchase', ['supplier_id' => $supplier, 'lines' => [['item_id' => $item, 'quantity' => '1', 'unit_price' => 500]], 'received_now' => '1', 'pay_now' => '1', 'checkout' => ['method_id' => 1], 'request_key' => (string) Str::uuid()])->assertOk()->json('id');
        $payment = DB::table('commerce_settlements')->first();
        $this->assertNull($payment->movement_id);
        $line = DB::table('purchase_lines')->first();
        $purchase->returnGoods($id, ['lines' => [['line_id' => $line->id, 'quantity' => '1']], 'reason' => 'Return damaged book', 'request_key' => (string) Str::uuid()]);
        $purchase->refund($id, ['payment_id' => $payment->id, 'amount' => 500, 'reason' => 'Supplier returned money', 'request_key' => (string) Str::uuid()]);
        $this->assertSame(100, Ledger::expected($session));
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('commerce_settlements', 2);
        $this->assertSame(0, $purchase->balance($id)['refund_due']);
    }

    public function test_dashboard_records_arrival_once_separately_from_system_login_history(): void
    {
        $this->travelTo(now()->startOfSecond());
        Event::dispatch(new Login('web', $this->cashier, false));
        $this->assertDatabaseCount('attendance_intervals', 0);
        $this->assertTrue(Attendance::canClockIn($this->cashier));
        $this->get('/admin/dashboard')->assertOk()->assertSee('Record arrival');
        $this->post('/actions/attendance-in', ['return_to' => '/admin/dashboard'])->assertRedirect('/admin/dashboard');
        $original = DB::table('attendance_intervals')->first();
        $this->assertFalse(Attendance::canClockIn($this->cashier));
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('Record arrival');
        $this->travel(5)->minutes();
        Event::dispatch(new Login('web', $this->cashier, false));
        $this->assertDatabaseCount('attendance_intervals', 1);
        $this->assertSame(2, DB::table('audit_events')->where('action', 'auth.login')->count());
        $this->assertDatabaseHas('attendance_intervals', ['id' => $original->id, 'original_in' => $original->original_in, 'effective_in' => $original->original_in]);
        $this->postJson('/actions/attendance-out')->assertOk();
        $this->assertTrue(Attendance::canClockIn($this->cashier));
        $this->get('/admin/dashboard')->assertOk()->assertSee('Record arrival');
        $this->travel(1)->minutes();
        $this->postJson('/actions/attendance-in')->assertOk();
        $this->postJson('/actions/attendance-in')->assertOk();
        $this->assertDatabaseCount('attendance_intervals', 2);
        $this->get('/admin/attendance')->assertOk()->assertSee('System login history')->assertSee('Library agent');
    }

    public function test_only_shift_leader_can_correct_attendance_with_reason_without_rewriting_original_time(): void
    {
        $this->travelTo(now()->startOfSecond()->subHour());
        $id = (new Attendance($this->cashier))->clockIn();
        $original = DB::table('attendance_intervals')->find($id)->original_in;
        $this->travel(30)->minutes();
        (new Attendance($this->cashier))->clockOut();
        $this->travel(30)->minutes();
        $data = ['effective_in' => CarbonImmutable::parse($original, 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d\TH:i:sP'), 'effective_out' => now('Africa/Cairo')->subMinutes(10)->format('Y-m-d\TH:i:sP'), 'reason' => 'Verified with shift leader'];
        $this->postJson('/actions/attendance-correct/'.$id, $data)->assertForbidden();
        $this->actingAs($this->manager)->postJson('/actions/attendance-correct/'.$id, array_replace($data, ['reason' => '']))->assertUnprocessable();
        $this->postJson('/actions/attendance-correct/'.$id, $data)->assertOk();
        $this->assertDatabaseHas('attendance_intervals', ['id' => $id, 'original_in' => $original]);
        $this->assertDatabaseHas('audit_events', ['action' => 'attendance.corrected', 'reason' => $data['reason'], 'actor_id' => $this->manager->id]);
        $this->get('/admin/audit?search=Attendance%20corrected')->assertOk()->assertSee('Attendance corrected')->assertSee($data['reason']);
        $this->postJson('/actions/attendance-correct/'.$id, array_replace($data, ['effective_out' => CarbonImmutable::parse($original, 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d\TH:i:sP')]))->assertUnprocessable();
    }

    public function test_attendance_history_is_private_and_overlapping_or_future_corrections_are_rejected(): void
    {
        $this->travelTo(now()->startOfSecond()->subHours(2));
        $id = (new Attendance($this->cashier))->clockIn();
        $this->travel(30)->minutes();
        (new Attendance($this->cashier))->clockOut();
        $this->travel(30)->minutes();
        (new Attendance($this->cashier))->clockIn();
        $this->travel(60)->minutes();
        $this->actingAs($this->manager);
        $data = ['effective_in' => now('Africa/Cairo')->subHours(2)->format('Y-m-d\TH:i:sP'), 'effective_out' => now('Africa/Cairo')->format('Y-m-d\TH:i:sP'), 'reason' => 'Overlapping shift'];
        $this->postJson('/actions/attendance-correct/'.$id, $data)->assertUnprocessable();
        $other = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->actingAs($other)->get('/admin/attendance')->assertOk()->assertDontSee('Library agent')->assertDontSee('/actions/attendance-correct', false);
    }

    public function test_customer_profile_combines_service_product_and_payment_history_without_other_customers(): void
    {
        $id = $this->postJson('/actions/service-order', $this->serviceData())->assertOk()->json('id');
        $order = DB::table('orders')->find($id);
        $other = (new Operations($this->cashier))->customer(['name' => 'Private other buyer', 'contact' => '022']);
        $stock = new Inventory($this->manager);
        $item = $stock->item(['code' => 'BOOK', 'name' => 'Notebook', 'kind' => 'retail', 'unit' => 'piece', 'price' => 500, 'active' => 1, 'request_key' => (string) Str::uuid()]);
        $stock->adjust($item, ['direction' => 'in', 'quantity' => '3', 'unit_cost' => 100, 'reason' => 'Initial stock', 'request_key' => (string) Str::uuid()]);
        $sale = (new ProductSales($this->cashier))->create(['customer_id' => $order->customer_id, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'request_key' => (string) Str::uuid()]);
        (new ProductSales($this->cashier))->create(['customer_id' => $other, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'request_key' => (string) Str::uuid()]);
        $reference = DB::table('product_sales')->where('id', $sale)->value('reference');
        $this->get('/admin/customers?customer='.$order->customer_id)->assertOk()->assertSee('Loyal customer')->assertSee('Custom binding')->assertSee('Notebook')->assertSee($reference)->assertSee('EGP 17.50')->assertDontSee('Private other buyer');
        $this->get('/admin/customers?search=010123')->assertOk()->assertSee('Loyal customer')->assertDontSee('Private other buyer');
        $this->get('/admin/customers?customer=999999')->assertNotFound();
        $this->get('/admin/orders?customer='.$order->customer_id)->assertOk()->assertSee('value="'.$order->customer_id.'" selected', false);
        $worker = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->actingAs($worker)->get('/admin/customers?customer='.$order->customer_id)->assertForbidden();
    }

    public function test_customer_profile_includes_actual_collections_returns_and_refunds(): void
    {
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash']);
        $order = $this->postJson('/actions/service-order', $this->serviceData())->assertOk()->json('id');
        $customer = DB::table('orders')->where('id', $order)->value('customer_id');
        $payment = (new Operations($this->cashier))->payment($order, ['method_id' => 2, 'amount' => 500, 'request_key' => (string) Str::uuid()]);
        $stock = new Inventory($this->manager);
        $item = $stock->item(['code' => 'REFUND', 'name' => 'Returned notebook', 'kind' => 'retail', 'unit' => 'piece', 'price' => 500, 'active' => 1, 'request_key' => (string) Str::uuid()]);
        $stock->adjust($item, ['direction' => 'in', 'quantity' => '1', 'unit_cost' => 100, 'reason' => 'Initial stock', 'request_key' => (string) Str::uuid()]);
        $sales = new ProductSales($this->manager);
        $sale = $sales->create(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'checkout' => ['method_id' => 2, 'amount' => 500], 'request_key' => (string) Str::uuid()]);
        $settlement = DB::table('commerce_settlements')->where('document_id', $sale)->value('id');
        $line = DB::table('product_sale_lines')->where('sale_id', $sale)->value('id');
        $sales->returnGoods($sale, ['lines' => [['line_id' => $line, 'quantity' => '1', 'disposition' => 'restock']], 'reason' => 'Customer returned notebook', 'request_key' => (string) Str::uuid()]);
        $sales->refund($sale, ['payment_id' => $settlement, 'amount' => 500, 'reason' => 'Returned to customer', 'request_key' => (string) Str::uuid()]);
        $this->get('/admin/customers?customer='.$customer)->assertOk()->assertSee('Product collection')->assertSee('Product refund paid')->assertSee('Customer returned notebook')->assertSee('EGP 7.50')->assertSee('−5.00')->assertSee(DB::table('payments')->where('id', $payment)->value('reference'));
    }

    public function test_upgrade_renames_the_legacy_brand_and_keeps_historical_drawer_movements(): void
    {
        DB::table('settings')->where('key', 'organization')->update(['value' => 'سايبر كوين']);
        $drawer = DB::table('drawers')->insertGetId(['code' => 'OLD', 'name' => 'Existing drawer']);
        $op = new Operations($this->manager);
        $session = $op->openSession(['drawer_id' => $drawer, 'opening_float' => 1000]);
        $op->movement($session, ['kind' => 'paid_out', 'amount' => 100, 'category' => 'supplier_payments', 'reason' => 'Historical supplier expense', 'request_key' => (string) Str::uuid()]);
        $before = DB::table('cash_movements')->get()->toJson();
        $migration = require database_path('migrations/2026_10_30_082438_separate_supplier_payments_from_drawer_and_rename_library.php');
        $migration->up();
        $this->assertSame('مكتبة كوين', DB::table('settings')->where('key', 'organization')->value('value'));
        $this->assertSame($before, DB::table('cash_movements')->get()->toJson());
        $this->assertSame(900, Ledger::expected($session));
        DB::table('settings')->where('key', 'organization')->update(['value' => 'Custom business name']);
        $migration->up();
        $this->assertSame('Custom business name', DB::table('settings')->where('key', 'organization')->value('value'));
    }

    public function test_arabic_brand_and_new_tabs_are_visible(): void
    {
        $this->withSession(['locale' => 'ar'])->get('/admin/dashboard')->assertOk()->assertSee('مكتبة كوين')->assertSee('العملاء')->assertSee('الحضور والانصراف')->assertDontSee('سايبر كوين');
        $this->get('/admin/login')->assertRedirect();
    }
}
