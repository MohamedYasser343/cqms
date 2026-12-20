<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Operations;
use App\Domain\Staffing;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Feature tests (PHPUnit, in-process HTTP + domain calls, in-memory SQLite): the audit/activity history page explains who changed what, searches and paginates, and never leaks passwords or raw payloads.
 */
class AuditHistoryTest extends TestCase
{
    use DatabaseMigrations;

    private User $admin;

    private int $line;

    private int $firstEmployee;

    private int $nextEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Nour', 'roles' => ['admin'], 'active' => true]);
        (new Administration($this->admin))->settings(['organization' => 'Audit demo', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        $this->firstEmployee = DB::table('employees')->insertGetId(['user_id' => User::factory()->create()->id, 'code' => 'FIRST', 'name' => 'Mariam']);
        $this->nextEmployee = DB::table('employees')->insertGetId(['user_id' => User::factory()->create()->id, 'code' => 'NEXT', 'name' => 'Salma']);
        $op = new Operations($this->admin);
        $service = $op->service(['code' => 'HAIR', 'name' => 'Hair styling', 'price' => 10000, 'policy' => 'flexible', 'active' => 1]);
        $customer = $op->customer(['name' => 'Aya', 'contact' => '01012345678']);
        $order = $op->draft(['customer_id' => $customer, 'lines' => [['service_id' => $service, 'employee_id' => $this->firstEmployee]]]);
        $op->issue($order, ['policy' => 'flexible']);
        $this->line = DB::table('order_lines')->where('order_id', $order)->value('id');
        $this->actingAs($this->admin)->withSession(['locale' => 'en']);
    }

    public function test_assignment_history_explains_who_changed_which_service_and_preserves_names(): void
    {
        (new Operations($this->admin))->assign($this->line, $this->nextEmployee, 'Customer requested Salma');
        DB::table('employees')->where('id', $this->nextEmployee)->update(['name' => 'Renamed employee']);
        $this->get('/admin/audit?activity=assignments')->assertOk()->assertSee('Service employee changed')->assertSee('Hair styling')->assertSee('Aya')->assertSee('Mariam')->assertSee('Salma')->assertSee('Nour')->assertSee('Customer requested Salma')->assertDontSee('Renamed employee')->assertDontSee('employee_id')->assertDontSee('work.assigned');
        $snapshot = json_decode(DB::table('audit_events')->where('action', 'work.assigned')->value('after_json'), true);
        $this->assertSame('Salma', $snapshot['employee_name']);
    }

    public function test_older_assignment_logs_and_unassignment_are_readable_in_egyptian_arabic(): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->admin->id, 'action' => 'work.assigned', 'entity_type' => 'order_lines', 'entity_id' => $this->line, 'before_json' => json_encode(['employee_id' => $this->firstEmployee]), 'after_json' => json_encode(['employee_id' => null]), 'posted_at' => Operations::now()]);
        $this->withSession(['locale' => 'ar'])->get('/admin/audit?activity=assignments')->assertOk()->assertSee('اتغيّر الموظف المسؤول عن الخدمة')->assertSee('Mariam')->assertSee('لسه متعيّنش')->assertSee('مش مكتوب سبب')->assertDontSee('employee_id');
    }

    public function test_search_finds_order_service_actor_and_translated_activity_and_keeps_filters_between_pages(): void
    {
        for ($index = 0; $index < 22; $index++) {
            (new Operations($this->admin))->assign($this->line, $index % 2 ? $this->firstEmployee : $this->nextEmployee, 'Shift coverage');
        }
        $this->get('/admin/audit?activity=assignments&search=Hair')->assertOk()->assertSee('Hair styling')->assertSee('page=2', false)->assertSee('activity=assignments', false)->assertSee('search=Hair', false);
        $this->get('/admin/audit?activity=assignments&search=Nour&page=2')->assertOk()->assertSee('Hair styling');
        $this->withSession(['locale' => 'ar'])->get('/admin/audit?search='.urlencode('اتغيّر الموظف المسؤول عن الخدمة'))->assertOk()->assertSee('Hair styling');
        $this->get('/admin/audit?search=NOT-A-MATCH')->assertOk()->assertSee('مفيش حركات بالمواصفات دي. جرّب تغيّر البحث.');
    }

    public function test_audit_keeps_access_restrictions_and_does_not_show_passwords_or_raw_payloads(): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->admin->id, 'action' => 'user.saved', 'entity_type' => 'users', 'entity_id' => $this->admin->id, 'after_json' => json_encode(['name' => 'Nour', 'password' => 'private-secret', 'request_key' => 'private-key']), 'posted_at' => Operations::now()]);
        $this->get('/admin/audit')->assertOk()->assertSee('User details saved')->assertDontSee('private-secret')->assertDontSee('private-key')->assertDontSee('<pre', false);
        $cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        $this->actingAs($cashier)->get('/admin/audit')->assertForbidden();
    }

    public function test_filters_validate_date_ranges_and_historical_logs_with_missing_details_still_render(): void
    {
        DB::table('audit_events')->insert(['action' => 'legacy.unknown', 'entity_type' => 'unknown', 'entity_id' => 900, 'after_json' => 'invalid JSON', 'posted_at' => Operations::now()]);
        $this->get('/admin/audit')->assertOk()->assertSee('Other activity')->assertSee('System')->assertSee('No extra details were recorded.');
        $this->get('/admin/audit?from=2026-10-25&to=2026-10-24')->assertOk()->assertSee('Check your search and dates. The end date must be on or after the start date.');
        $this->get('/admin/audit?to=2099-12-31')->assertOk()->assertDontSee('Check your search and dates.');
        $this->get('/admin/audit?search[]=x')->assertOk()->assertSee('Check your search and dates.');
        $this->get('/admin/audit?from[]=2026-10-24&to=2026-10-25')->assertOk()->assertSee('Check your search and dates.');
    }

    public function test_cash_shortages_and_appointment_time_changes_use_readable_values(): void
    {
        $op = new Operations($this->admin);
        $drawer = DB::table('drawers')->insertGetId(['code' => 'AUDIT', 'name' => 'Audit drawer']);
        $session = $op->openSession(['drawer_id' => $drawer, 'opening_float' => 1000]);
        $op->closeSession($session, ['counted' => 950, 'reason' => 'Missing coins']);
        $staff = new Staffing($this->admin);
        $schedule = ['employee_id' => $this->firstEmployee, 'starts_at' => '2026-10-24T09:00', 'ends_at' => '2026-10-24T10:00'];
        $appointment = $staff->schedule($schedule);
        $staff->schedule(array_replace($schedule, ['starts_at' => '2026-10-24T11:00', 'ends_at' => '2026-10-24T12:00']), $appointment);
        $this->get('/admin/audit')->assertOk()->assertSee('EGP -0.50')->assertSee('09:00 +03:00')->assertSee('11:00 +03:00');
    }

    public function test_assignment_keeps_an_explicit_anonymous_customer_and_search_finds_legacy_employees(): void
    {
        $order = DB::table('order_lines')->where('id', $this->line)->value('order_id');
        $customer = DB::table('orders')->where('id', $order)->value('customer_id');
        $op = new Operations($this->admin);
        $service = $op->service(['code' => 'FREE', 'name' => 'Complimentary printing', 'price' => 0, 'policy' => 'before', 'active' => 1]);
        $order = $op->draft(['lines' => [['service_id' => $service, 'employee_id' => $this->firstEmployee, 'reason' => 'Complimentary service']]]);
        $op->issue($order, ['policy' => 'before']);
        $line = DB::table('order_lines')->where('order_id', $order)->value('id');
        $op->assign($line, $this->nextEmployee, 'Customer choice');
        $op->linkCustomer($order, ['customer_id' => $customer, 'reason' => 'Customer identified later']);
        $this->get('/admin/audit?activity=assignments')->assertOk()->assertSee('Walk-in')->assertDontSee('Aya');
        DB::table('audit_events')->insert(['actor_id' => $this->admin->id, 'action' => 'work.assigned', 'entity_type' => 'order_lines', 'entity_id' => $this->line, 'before_json' => json_encode(['employee_id' => $this->firstEmployee]), 'after_json' => json_encode(['employee_id' => $this->nextEmployee]), 'posted_at' => Operations::now()]);
        $this->get('/admin/audit?activity=assignments&search=Mariam')->assertOk()->assertSee('Mariam')->assertSee('Salma');
    }

    public function test_nested_sale_details_show_named_services_and_money_without_internal_payloads(): void
    {
        $order = DB::table('order_lines')->where('id', $this->line)->first();
        DB::table('audit_events')->insert(['actor_id' => $this->admin->id, 'action' => 'daily.service', 'entity_type' => 'commerce', 'entity_id' => $order->order_id, 'after_json' => json_encode(['lines' => [['service_id' => $order->service_id, 'employee_id' => $this->firstEmployee]], 'checkout' => ['amount' => 10000, 'password' => 'hidden-checkout-secret'], 'request_key' => 'internal-key']), 'posted_at' => Operations::now()]);
        $this->get('/admin/audit')->assertOk()->assertSee('Item 1 · Service')->assertSee('Item 1 · Assigned employee')->assertSee('Mariam')->assertSee('Payment details · Amount')->assertSee('EGP 100.00')->assertDontSee('hidden-checkout-secret')->assertDontSee('internal-key');
    }
}
