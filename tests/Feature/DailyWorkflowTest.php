<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Inventory;
use App\Domain\Ledger;
use App\Domain\Operations;
use App\Domain\Purchasing;
use App\Filament\Pages\Orders;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests: the daily screens (dashboard greeting, role actions, drawer state) and the service-payment flow, including idempotent retries that must not duplicate cash.
 */
class DailyWorkflowTest extends TestCase
{
    use DatabaseMigrations;

    private User $cashier;

    private int $service;

    private int $employee;

    private int $supplier;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($admin))->settings(['organization' => 'Daily work', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        $this->cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        $this->employee = DB::table('employees')->insertGetId(['user_id' => $this->cashier->id, 'name' => 'Counter employee', 'code' => 'COUNTER']);
        $this->service = (new Operations($admin))->service(['code' => 'SIMPLE', 'name' => 'Simple service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $this->supplier = (new Purchasing($admin))->supplier(['name' => 'Supplier', 'contact' => '010', 'request_key' => (string) Str::uuid()]);
        $this->item = (new Inventory($admin))->item(['code' => 'ITEM', 'name' => 'Product', 'kind' => 'retail', 'unit' => 'piece', 'price' => 500, 'active' => 1, 'request_key' => (string) Str::uuid()]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        DB::table('payment_methods')->insert(['code' => 'CASH', 'name' => 'Cash', 'kind' => 'cash', 'reference_required' => 0]);
        $this->actingAs($this->cashier)->withSession(['locale' => 'en']);
    }

    public function test_dashboard_greets_the_signed_in_user_using_the_business_timezone(): void
    {
        $this->cashier->update(['name' => 'Nour Hassan']);
        $this->travelTo(Carbon::parse('2026-10-24 04:00:00', 'UTC'));
        $this->get('/admin/dashboard')->assertOk()->assertSee('Good morning, Nour')->assertSee('Start a transaction');
        $this->travelTo(Carbon::parse('2026-10-24 12:00:00', 'UTC'));
        $this->get('/admin/dashboard')->assertOk()->assertSee('Good afternoon, Nour');
        $this->travelTo(Carbon::parse('2026-10-24 17:00:00', 'UTC'));
        $this->get('/admin/dashboard')->assertOk()->assertSee('Good evening, Nour');
        $this->travelBack();
    }

    public function test_arabic_dashboard_shows_actions_for_the_users_role(): void
    {
        $this->cashier->update(['name' => 'نور حسن', 'roles' => ['employee']]);
        $this->travelTo(Carbon::parse('2026-10-24 04:00:00', 'UTC'));
        $this->withSession(['locale' => 'ar'])->get('/admin/dashboard')->assertOk()
            ->assertSee('صباح الخير، نور')->assertSee('مافيش خدمات مستنياك.')->assertDontSee('معاملة جديدة');
        $this->cashier->update(['roles' => ['manager']]);
        $this->get('/admin/dashboard')->assertOk()->assertSee('ابدأ معاملة')->assertSee('معاملة جديدة');
        $this->travelBack();
    }

    public function test_dashboard_cash_action_reflects_their_own_open_drawer(): void
    {
        $this->get('/admin/dashboard')->assertOk()->assertSee('Open cash drawer')->assertDontSee('Cash handover');
        $drawer = DB::table('drawers')->insertGetId(['code' => 'WELCOME', 'name' => 'Welcome drawer', 'active' => 1]);
        (new Operations($this->cashier))->openSession(['drawer_id' => $drawer, 'opening_float' => 0]);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Cash handover')->assertDontSee('Open cash drawer');
        $this->withSession(['locale' => 'ar'])->get('/admin/dashboard')->assertOk()->assertSee('تسليم النقدية');
    }

    public function test_cash_drawer_opens_with_the_service_payment_and_retries_do_not_duplicate_cash(): void
    {
        $drawer = DB::table('drawers')->insertGetId(['code' => 'COUNTER', 'name' => 'Counter', 'active' => 1]);
        $data = array_replace($this->serviceData(), ['checkout' => ['method_id' => 2, 'opening_float' => 5000]]);
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $this->postJson('/actions/service-order', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $session = DB::table('cash_sessions')->first();
        $this->assertSame($drawer, $session->drawer_id);
        $this->assertSame($this->cashier->id, $session->cashier_id);
        $this->assertSame(6000, Ledger::expected($session->id));
        $this->assertDatabaseHas('payments', ['order_id' => $id, 'session_id' => $session->id, 'amount' => 1000]);
        $next = array_replace($data, ['request_key' => (string) Str::uuid()]);
        $this->postJson('/actions/service-order', $next)->assertOk();
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertSame(7000, Ledger::expected($session->id));
    }

    public function test_cash_purchase_is_recorded_once_without_opening_or_deducting_a_drawer(): void
    {
        $drawer = DB::table('drawers')->insertGetId(['code' => 'COUNTER', 'name' => 'Counter', 'active' => 1]);
        $data = ['supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'quantity' => '2', 'unit_price' => 200]], 'received_now' => '1', 'pay_now' => '1', 'checkout' => ['method_id' => 2, 'drawer_id' => $drawer, 'opening_float' => 1000], 'request_key' => (string) Str::uuid()];
        $id = $this->postJson('/actions/quick-purchase', $data)->assertOk()->json('id');
        $this->postJson('/actions/quick-purchase', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 2000]);
        $this->assertDatabaseHas('commerce_settlements', ['document_id' => $id, 'amount' => 400]);
    }

    public function test_cash_purchase_does_not_depend_on_drawer_funds(): void
    {
        $drawer = DB::table('drawers')->insertGetId(['code' => 'COUNTER', 'name' => 'Counter', 'active' => 1]);
        $data = ['supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'quantity' => '2', 'unit_price' => 200]], 'received_now' => '1', 'pay_now' => '1', 'checkout' => ['method_id' => 2, 'drawer_id' => $drawer, 'opening_float' => 100], 'request_key' => (string) Str::uuid()];
        $this->postJson('/actions/quick-purchase', $data)->assertOk();
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_inline_drawer_opening_preserves_ownership_and_cash_permissions(): void
    {
        $drawer = DB::table('drawers')->insertGetId(['code' => 'COUNTER', 'name' => 'Counter', 'active' => 1]);
        $other = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        (new Operations($other))->openSession(['drawer_id' => $drawer, 'opening_float' => 0]);
        $data = array_replace($this->serviceData(), ['checkout' => ['method_id' => 2, 'drawer_id' => $drawer, 'opening_float' => 0]]);
        $this->postJson('/actions/service-order', $data)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->cashier->update(['roles' => ['employee']]);
        $this->postJson('/actions/service-order', $data)->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_noncash_and_deferred_service_do_not_open_a_cash_drawer(): void
    {
        $data = $this->serviceData();
        $data['checkout']['opening_float'] = 5000;
        $this->postJson('/actions/service-order', $data)->assertOk();
        $data = array_replace($data, ['collect_now' => '0', 'customer' => ['name' => 'Later', 'contact' => '010'], 'checkout' => ['method_id' => 2, 'opening_float' => 5000], 'request_key' => (string) Str::uuid()]);
        $this->postJson('/actions/service-order', $data)->assertOk();
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cash_product_checkout_uses_the_same_inline_drawer_and_retry_is_safe(): void
    {
        DB::table('drawers')->insert(['code' => 'COUNTER', 'name' => 'Counter', 'active' => 1]);
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Inventory($admin))->adjust($this->item, ['direction' => 'in', 'quantity' => '4', 'unit_cost' => 200, 'reason' => 'Opening stock', 'request_key' => (string) Str::uuid()]);
        $data = ['lines' => [['item_id' => $this->item, 'quantity' => '2']], 'collect_now' => '1', 'checkout' => ['method_id' => 2, 'amount' => 1000, 'opening_float' => 0], 'request_key' => (string) Str::uuid()];
        $id = $this->postJson('/actions/product-sale', $data)->assertOk()->json('id');
        $this->postJson('/actions/product-sale', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertSame(1000, Ledger::expected(DB::table('cash_sessions')->value('id')));
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 2000]);
    }

    public function test_failed_service_checkout_rolls_back_the_inline_drawer(): void
    {
        DB::table('drawers')->insert(['code' => 'COUNTER', 'name' => 'Counter', 'active' => 1]);
        $data = array_replace($this->serviceData(), ['checkout' => ['method_id' => 2, 'opening_float' => 5000, 'tendered' => 100]]);
        $this->postJson('/actions/service-order', $data)->assertUnprocessable();
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_service_payment_and_finished_work_are_recorded_once_in_one_save(): void
    {
        $data = $this->serviceData() + ['finished' => true];
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $this->postJson('/actions/service-order', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('orders', ['id' => $id, 'lifecycle' => 'issued']);
        $this->assertDatabaseHas('order_lines', ['order_id' => $id, 'state' => 'completed', 'employee_id' => $this->employee]);
        $this->assertSame(0, Ledger::order($id)['due']);
        $this->assertDatabaseHas('payment_allocations', ['delivery_state' => 'completed']);
        $this->postJson('/actions/service-order', array_replace($data, ['finished' => false]))->assertUnprocessable();
    }

    public function test_finished_shortcut_preserves_assignment_permissions_and_completed_payment_state(): void
    {
        $otherUser = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $otherEmployee = DB::table('employees')->insertGetId(['user_id' => $otherUser->id, 'name' => 'Another employee', 'code' => 'OTHER']);
        $data = array_replace($this->serviceData(), ['finished' => true, 'lines' => [['service_id' => $this->service, 'employee_id' => $otherEmployee]]]);
        $this->postJson('/actions/service-order', $data)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $data = array_replace($this->serviceData(), ['finished' => true, 'collect_now' => '2', 'customer' => ['name' => 'Finished customer', 'contact' => '010'], 'checkout' => ['amount' => 300, 'method_id' => 1, 'external_reference' => 'FINISHED-300']]);
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $this->assertDatabaseHas('payment_allocations', ['delivery_state' => 'completed', 'amount' => 300]);
        $this->assertSame(700, Ledger::order($id)['due']);
    }

    public function test_failed_checkout_does_not_leave_a_customer_or_an_order(): void
    {
        $data = array_replace($this->serviceData(), ['customer' => ['name' => 'New customer', 'contact' => '010'], 'checkout' => ['method_id' => 2]]);
        $this->postJson('/actions/service-order', $data)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_named_customer_can_pay_later_and_finish_from_the_daily_workspace(): void
    {
        $data = array_replace($this->serviceData(), ['collect_now' => '0', 'customer' => ['name' => 'Later customer', 'contact' => '011']]);
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $line = DB::table('order_lines')->where('order_id', $id)->value('id');
        $this->postJson('/actions/finish-service/'.$line, ['request_key' => (string) Str::uuid()])->assertOk();
        $this->assertSame(1000, Ledger::order($id)['due']);
        $this->assertDatabaseHas('order_lines', ['id' => $line, 'state' => 'completed']);
        $this->assertDatabaseCount('payments', 0);
        $employee = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->actingAs($employee)->postJson('/actions/service-order', $data)->assertForbidden();
    }

    public function test_purchase_receipt_and_payment_commit_together_and_retry_safely(): void
    {
        $data = ['supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'quantity' => '2', 'unit_price' => 200]], 'received_now' => '1', 'pay_now' => '1', 'checkout' => ['method_id' => 1, 'external_reference' => 'BANK-PURCHASE'], 'request_key' => (string) Str::uuid()];
        $id = $this->postJson('/actions/quick-purchase', $data)->assertOk()->json('id');
        $this->postJson('/actions/quick-purchase', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('purchase_receipts', 1);
        $this->assertDatabaseCount('commerce_settlements', 1);
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 2000, 'stock_value' => 400]);
        $this->assertSame(0, (new Purchasing($this->cashier))->balance($id)['due']);
    }

    public function test_invalid_purchase_payment_rolls_back_stock_and_purchase(): void
    {
        $data = ['supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'quantity' => '2', 'unit_price' => 200]], 'received_now' => '1', 'pay_now' => '1', 'checkout' => ['method_id' => 1], 'request_key' => (string) Str::uuid()];
        $this->postJson('/actions/quick-purchase', $data)->assertUnprocessable();
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 0]);
    }

    public function test_partial_payment_keeps_the_balance_and_a_later_purchase_does_not_invent_stock_or_money(): void
    {
        $data = array_replace($this->serviceData(), ['collect_now' => '2', 'customer' => ['name' => 'Part payment', 'contact' => '010'], 'checkout' => ['amount' => 300, 'method_id' => 1, 'external_reference' => 'PART-300']]);
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $this->assertSame(700, Ledger::order($id)['due']);
        $this->assertDatabaseHas('payments', ['order_id' => $id, 'amount' => 300]);
        $purchase = ['supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'quantity' => '2', 'unit_price' => 200]], 'received_now' => '0', 'pay_now' => '0', 'request_key' => (string) Str::uuid()];
        $this->postJson('/actions/quick-purchase', $purchase)->assertOk();
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('purchase_receipts', 0);
        $this->assertDatabaseCount('commerce_settlements', 0);
        $this->assertDatabaseHas('stock_items', ['id' => $this->item, 'quantity' => 0]);
    }

    public function test_debt_without_a_customer_and_payment_before_delivery_are_rejected_without_writes(): void
    {
        $this->postJson('/actions/service-order', array_replace($this->serviceData(), ['collect_now' => '0']))->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->postJson('/actions/quick-purchase', ['supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'quantity' => '2', 'unit_price' => 200]], 'received_now' => '0', 'pay_now' => '1', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cashier_can_find_and_assign_work_saved_for_later_assignment(): void
    {
        $data = $this->serviceData();
        unset($data['lines'][0]['employee_id']);
        $id = $this->postJson('/actions/service-order', $data)->assertOk()->json('id');
        $line = DB::table('order_lines')->where('order_id', $id)->value('id');
        $this->get('/admin/dashboard')->assertOk()->assertSee('/actions/assign/'.$line, false)->assertDontSee('/actions/finish-service/'.$line, false);
        $this->get('/admin/orders?order='.$id)->assertOk()->assertSee('/actions/assign/'.$line, false);
        $this->postJson('/actions/assign/'.$line, ['employee_id' => $this->employee])->assertOk();
        $this->get('/admin/dashboard')->assertOk()->assertSee('/actions/finish-service/'.$line, false);
        $worker = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->actingAs($worker)->postJson('/actions/assign/'.$line, ['employee_id' => $this->employee])->assertForbidden();
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('/actions/finish-service/'.$line, false);
    }

    public function test_daily_navigation_includes_customers_and_attendance_and_forms_have_no_wizard(): void
    {
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        $this->actingAs($admin);
        $page = $this->get('/admin/dashboard')->assertOk();
        $html = $page->getContent();
        preg_match_all('/class="fi-sidebar-item-btn"/', $html, $links);
        $this->assertCount(7, $links[0]);
        foreach (['/admin/orders', '/admin/product-sales', '/admin/purchasing'] as $url) {
            $page = $this->get($url)->assertOk()->assertDontSee('data-guided', false);
            if ($url === '/admin/orders') {
                $page->assertSee('/actions/service-order', false)->assertDontSee('/actions/draft', false);
            }
            if ($url === '/admin/purchasing') {
                $page->assertSee('/actions/quick-purchase', false);
            }
        }
    }

    public function test_manage_shows_only_pending_review_count_and_links_requests_to_their_order(): void
    {
        try {
            $id = $this->postJson('/actions/service-order', $this->serviceData())->assertOk()->json('id');
            $line = DB::table('order_lines')->where('order_id', $id)->value('id');
            $payment = DB::table('payments')->where('order_id', $id)->value('id');
            $request = $this->postJson('/actions/financial-request/'.$line, ['kind' => 'credit', 'amount' => 100, 'reason' => 'Service price correction'])->assertOk()->json('id');
            $note = $this->postJson('/actions/correction-note/'.$payment, ['reason' => 'Receipt discrepancy'])->assertOk()->json('id');
            $this->get('/admin/approvals')->assertForbidden();
            $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
            $this->actingAs($admin);
            $this->get('/admin/manage')->assertOk()->assertSee('Requests needing review')->assertSee('data-pending-reviews="2"', false);
            $url = Orders::getUrl(['order' => $id]);
            $this->get('/admin/approvals')->assertOk()->assertSee($url, false)->assertSee('Service price correction')->assertSee('Receipt discrepancy');
            $this->postJson('/actions/financial-reject/'.$request, ['reason' => 'Reviewed and declined'])->assertOk();
            $this->get('/admin/manage')->assertOk()->assertSee('data-pending-reviews="1"', false);
            $this->postJson('/actions/note-approve/'.$note, ['reason' => 'Reviewed receipt note'])->assertOk();
            $this->get('/admin/manage')->assertOk()->assertDontSee('/admin/approvals', false);
            $this->get('/admin/approvals')->assertOk()->assertSee('No requests need review.')->assertDontSee('Service price correction')->assertDontSee('Receipt discrepancy');
        } finally {
            DB::connection()->getSchemaBuilder()->disableForeignKeyConstraints();
        }
    }

    public function test_sales_return_home_and_the_log_includes_closed_services_and_products(): void
    {
        $this->post('/actions/service-order', $this->serviceData() + ['finished' => true, 'return_to' => '/admin/orders'])->assertRedirect('/admin/dashboard');
        $order = DB::table('orders')->first();
        $this->postJson('/actions/close-order/'.$order->id)->assertOk();
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Inventory($admin))->adjust($this->item, ['direction' => 'in', 'quantity' => '4', 'unit_cost' => 200, 'reason' => 'Opening stock', 'request_key' => (string) Str::uuid()]);
        $this->post('/actions/product-sale', ['lines' => [['item_id' => $this->item, 'quantity' => '2']], 'collect_now' => '1', 'checkout' => ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'LOG-SALE'], 'request_key' => (string) Str::uuid(), 'return_to' => '/admin/product-sales'])->assertRedirect('/admin/dashboard');
        $sale = DB::table('product_sales')->first();
        $this->get('/admin/dashboard')->assertOk()->assertSee('Sales log')->assertSee($order->reference)->assertSee($sale->reference)->assertSee('Simple service')->assertSee('Product')->assertDontSee('Customer orders');
        $this->get('/admin/dashboard?sales_search='.$order->reference)->assertOk()->assertSee('data-sale-kind="service"', false)->assertDontSee('data-sale-kind="product"', false);
        $this->get('/admin/dashboard?sales_search=Product')->assertOk()->assertSee($sale->reference)->assertDontSee($order->reference);
        $this->get('/admin/dashboard?sales_kind=service')->assertOk()->assertSee('data-sale-kind="service"', false)->assertDontSee('data-sale-kind="product"', false);
        $this->get('/admin/dashboard?sales_search=not-found')->assertOk()->assertSee('No matching sales. Try another search.');
        $this->actingAs($admin)->get('/admin/product-sales?sale='.$sale->id)->assertOk()->assertSee('/actions/product-return/'.$sale->id, false);
        $worker = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->actingAs($worker)->get('/admin/dashboard')->assertOk()->assertDontSee('data-sale-kind=', false)->assertDontSee($sale->reference)->assertDontSee($order->reference);
    }

    public function test_sales_log_is_paginated_and_excludes_drafts(): void
    {
        for ($index = 0; $index < 17; $index++) {
            $data = $this->serviceData();
            $data['checkout']['external_reference'] = 'LOG-'.$index;
            $this->postJson('/actions/service-order', $data)->assertOk();
        }
        $draft = (new Operations($this->cashier))->draft($this->serviceData());
        $this->get('/admin/dashboard')->assertOk()->assertSee('sales_page=2', false)->assertDontSee(DB::table('orders')->where('id', $draft)->value('reference'));
        $response = $this->get('/admin/dashboard?sales_page=2')->assertOk();
        preg_match_all('/data-sale-kind="service"/', $response->getContent(), $rows);
        $this->assertCount(2, $rows[0]);
    }

    /** @return array<string, mixed> */
    private function serviceData(): array
    {
        return ['lines' => [['service_id' => $this->service, 'employee_id' => $this->employee]], 'collect_now' => '1', 'checkout' => ['method_id' => 1, 'external_reference' => 'BANK-SERVICE'], 'request_key' => (string) Str::uuid()];
    }
}
