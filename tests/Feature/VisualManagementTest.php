<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Ledger;
use App\Domain\LocalTime;
use App\Domain\Operations;
use App\Domain\Reporting;
use App\Domain\Staffing;
use App\Domain\VisualPlanning;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisualManagementTest extends TestCase
{
    use DatabaseMigrations;

    private User $administrator;

    private Operations $operations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->administrator = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($this->administrator))->settings(['organization' => 'Visual test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        $this->operations = new Operations($this->administrator);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{order: int, line: int} */
    private function order(string $code): array
    {
        $customer = $this->operations->customer(['name' => 'Customer '.$code, 'contact' => '010']);
        $service = $this->operations->service(['code' => $code, 'name' => 'Service '.$code, 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $order = $this->operations->draft(['customer_id' => $customer, 'lines' => [['service_id' => $service]]]);
        $this->operations->issue($order, ['policy' => 'flexible']);

        return ['order' => $order, 'line' => (int) DB::table('order_lines')->where('order_id', $order)->value('id')];
    }

    public function test_chart_order_states_match_ledger_at_historical_cutoffs(): void
    {
        Carbon::setTestNow('2026-10-01 12:00:00');
        $first = $this->order('FIRST');
        $second = $this->order('SECOND');
        $this->operations->payment($first['order'], ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'REAL', 'request_key' => (string) Str::uuid()]);
        Carbon::setTestNow('2026-10-02 12:00:00');
        $this->operations->work($first['line'], 'start', ['reason' => 'Manager work']);
        $this->operations->work($first['line'], 'complete', ['reason' => 'Manager completion']);
        $this->operations->credit($first['line'], ['amount' => 100, 'reason' => 'Approved credit']);
        $this->operations->credit($second['line'], ['reason' => 'Cancel work'], true);
        foreach (['2026-10-01 23:59:59', '2026-10-02 23:59:59'] as $cutoff) {
            foreach (Reporting::orderStates($cutoff) as $state) {
                $ledger = Ledger::order($state['id'], $cutoff);
                foreach (['delivery', 'payment', 'due', 'refund_due'] as $key) {
                    $this->assertSame($ledger[$key], $state[$key], $cutoff.' '.$key);
                }
            }
        }
    }

    public function test_collection_series_use_local_dates_and_reconcile_including_negative_net(): void
    {
        Carbon::setTestNow('2026-10-01 22:30:00');
        $order = $this->order('CHART');
        $payment = $this->operations->payment($order['order'], ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'REAL', 'request_key' => (string) Str::uuid()]);
        Carbon::setTestNow('2026-10-03 12:00:00');
        $this->operations->credit($order['line'], ['amount' => 100, 'reason' => 'Approved credit']);
        $allocation = DB::table('payment_allocations')->where('payment_id', $payment)->value('id');
        $refund = $this->operations->requestRefund($order['order'], ['amount' => 100, 'method_id' => 1, 'reason' => 'Actual return', 'allocations' => [$allocation => 100]]);
        $this->operations->reviewRefund($refund, 'approve', ['reason' => 'Approved return']);
        $this->operations->disburse($refund, ['external_reference' => 'REAL-RETURN', 'request_key' => (string) Str::uuid()]);
        $filters = ['from' => '2026-10-01', 'to' => '2026-10-05', 'start' => LocalTime::dayStartUtc('2026-10-01'), 'end' => LocalTime::dayStartUtc('2026-10-06')];
        $charts = Reporting::charts($filters);
        $this->assertSame(0, $charts['series']['2026-10-01']['gross']);
        $this->assertSame(1000, $charts['series']['2026-10-02']['gross']);
        $this->assertSame(-100, $charts['series']['2026-10-03']['net']);
        $report = Reporting::financial($filters['start'], $filters['end']);
        foreach (['gross', 'refunds', 'net'] as $metric) {
            $this->assertSame($report[$metric], array_sum(array_column($charts['series'], $metric)));
        }
        $wide = Reporting::charts($filters + []);
        $this->assertCount(5, $wide['series']);
    }

    public function test_visual_week_enforces_employee_privacy_and_clips_overnight_continuations(): void
    {
        $first = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $second = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $employee = DB::table('employees')->insertGetId(['user_id' => $first->id, 'code' => 'ONE', 'name' => 'One']);
        $other = DB::table('employees')->insertGetId(['user_id' => $second->id, 'code' => 'TWO', 'name' => 'Two']);
        $staff = new Staffing($this->administrator);
        $published = $staff->schedule(['employee_id' => $employee, 'starts_at' => '2026-10-11T22:00', 'ends_at' => '2026-10-12T06:00', 'status' => 'published', 'reason' => 'Overnight test']);
        $staff->schedule(['employee_id' => $employee, 'starts_at' => '2026-10-13T09:00', 'ends_at' => '2026-10-13T17:00', 'status' => 'draft', 'reason' => 'Private draft']);
        $staff->schedule(['employee_id' => $other, 'starts_at' => '2026-10-12T09:00', 'ends_at' => '2026-10-12T17:00', 'status' => 'published', 'reason' => 'Other person']);
        request()->merge(['week' => '2026-10-14', 'employee_filter' => $other]);
        $view = VisualPlanning::week($first, 'schedule');
        $this->assertSame('2026-10-12', $view['week']);
        $this->assertSame([$published], $view['schedules']->pluck('id')->all());
        $this->assertSame([$employee], $view['planner_employees']->pluck('id')->all());
        $entry = $view['schedules']->first();
        $segment = VisualPlanning::segment($entry->starts_at, $entry->ends_at, $view['days'][0]);
        $this->assertSame('00:00', $segment['start']);
        $this->assertSame('06:00', $segment['end']);
        $this->assertTrue($segment['continues_before']);
        $this->assertCount(0, $view['timeline']);
        $this->assertSame(0, DB::table('attendance_intervals')->count());
        $this->assertSame(0, DB::table('cash_sessions')->count());
    }

    public function test_a_new_open_interval_has_a_visible_provisional_marker_without_counting_closed_time(): void
    {
        Carbon::setTestNow('2026-10-11 12:00:00');
        $segment = VisualPlanning::segment('2026-10-11 12:00:00', null, ['start' => strtotime('2026-10-11 00:00:00 UTC'), 'end' => strtotime('2026-10-12 00:00:00 UTC')]);
        $this->assertNotNull($segment);
        $this->assertGreaterThan(0, $segment['width']);
        $this->assertSame('15:00', $segment['start']);
    }
}
