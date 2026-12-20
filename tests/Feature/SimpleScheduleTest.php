<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\VisualPlanning;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Feature tests: the simple weekly schedule (Saturday start, one-save shifts, privacy, overlap and cancellation) with legacy complex endpoints removed.
 */
class SimpleScheduleTest extends TestCase
{
    use DatabaseMigrations;

    private User $manager;

    private User $employee;

    private int $employeeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withSession(['locale' => 'en']);
        $this->manager = User::factory()->create(['roles' => ['manager'], 'active' => true]);
        $this->employee = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->employeeId = DB::table('employees')->insertGetId(['user_id' => $this->employee->id, 'code' => 'SIMPLE', 'name' => 'Scheduled employee']);
        DB::table('settings')->insert(['key' => 'timezone', 'value' => 'Africa/Cairo']);
    }

    public function test_schedule_week_starts_on_saturday_in_the_business_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-10-23 22:00:00', 'UTC'));
        $week = VisualPlanning::week($this->manager, 'schedule');
        $this->assertSame('2026-10-24', $week['week']);
        $this->assertSame('2026-10-30', $week['week_end']);
        $this->assertSame('2026-10-17', $week['previous_week']);
        $this->assertSame('2026-10-31', $week['next_week']);
        $this->assertSame(['2026-10-24', '2026-10-25', '2026-10-26', '2026-10-27', '2026-10-28', '2026-10-29', '2026-10-30'], array_column($week['days'], 'date'));
        foreach (['2026-10-26', '2026-10-30'] as $date) {
            request()->merge(['week' => $date]);
            $this->assertSame('2026-10-24', VisualPlanning::week($this->manager, 'schedule')['week']);
        }
        request()->merge(['week' => '2026-10-31']);
        $this->assertSame('2026-10-31', VisualPlanning::week($this->manager, 'schedule')['week']);
        $this->travelBack();
    }

    public function test_one_save_makes_a_shift_visible_to_its_employee_without_breaks_or_a_reason(): void
    {
        $this->actingAs($this->manager)->postJson('/actions/schedule', $this->shift())->assertOk();
        $this->assertDatabaseHas('schedule_entries', ['employee_id' => $this->employeeId, 'status' => 'published']);
        $this->actingAs($this->employee)->get('/staff/'.$this->employeeId.'/schedule')->assertOk()->assertJsonCount(1)->assertJsonMissingPath('0.break_minutes');
        $page = $this->get('/admin/schedule')->assertOk();
        $page->assertDontSee('name="break_minutes"', false)->assertDontSee('name="reason"', false)->assertSee('/admin/attendance', false);
    }

    public function test_old_complex_scheduling_and_review_endpoints_remain_unavailable(): void
    {
        $administrator = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        $this->actingAs($administrator);
        foreach (['/admin/review', '/staff/'.$this->employeeId.'/attendance'] as $path) {
            $this->get($path)->assertNotFound();
        }
        foreach (['clock-in', 'clock-out', 'correction', 'correction-approve', 'correction-reject', 'template', 'generate', 'publish'] as $action) {
            $this->postJson('/actions/'.$action.'/1', [])->assertNotFound();
        }
        $this->assertDatabaseCount('attendance_intervals', 0);
    }

    public function test_schedule_permissions_privacy_overlap_and_cancellation(): void
    {
        $this->actingAs($this->manager)->postJson('/actions/schedule', $this->shift())->assertOk();
        $id = DB::table('schedule_entries')->value('id');
        $this->postJson('/actions/schedule', $this->shift())->assertUnprocessable();
        $this->postJson('/actions/schedule', ['employee_id' => $this->employeeId])->assertUnprocessable();
        $this->actingAs($this->employee)->postJson('/actions/schedule', $this->shift())->assertForbidden();
        $this->postJson('/actions/cancel-schedule/'.$id)->assertForbidden();
        $other = User::factory()->create(['roles' => ['employee'], 'active' => true]);
        $this->actingAs($other)->get('/staff/'.$this->employeeId.'/schedule')->assertForbidden();
        $this->get('/admin/schedule')->assertOk()->assertDontSee('data-shift="'.$id.'"', false);
        $this->actingAs($this->manager)->postJson('/actions/cancel-schedule/'.$id)->assertOk();
        $this->assertDatabaseHas('schedule_entries', ['id' => $id, 'status' => 'canceled']);
        $this->assertDatabaseHas('audit_events', ['action' => 'schedule.canceled', 'entity_id' => $id]);
        $this->postJson('/actions/schedule', $this->shift())->assertOk();
        $this->assertDatabaseCount('cash_sessions', 0);
    }

    public function test_schedule_remains_simple_and_financial_approvals_remain(): void
    {
        $administrator = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($administrator))->settings(['organization' => 'Simple schedule', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        $this->actingAs($administrator);
        foreach (['/admin/dashboard', '/admin/reports', '/admin/schedule'] as $path) {
            $page = $this->get($path)->assertOk();
            foreach (['My attendance', 'Attendance review', 'Planned versus actual hours', 'Attendance timing exceptions', 'Break minutes'] as $text) {
                $page->assertDontSee($text, false);
            }
        }
        $this->get('/admin/approvals')->assertOk()->assertSee('No requests need review.');
    }

    /** @return array{employee_id: int, starts_at: string, ends_at: string} */
    private function shift(): array
    {
        return ['employee_id' => $this->employeeId, 'starts_at' => '2026-10-19T09:00', 'ends_at' => '2026-10-19T17:00'];
    }
}
