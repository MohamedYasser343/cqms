<?php

namespace App\Domain;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class VisualPlanning
{
    /** @return array{week: string, week_end: string, previous_week: string, next_week: string, days: array, schedules: Collection, planner_employees: Collection, selected_employee: ?int, timezone: string} */
    public static function week(User $user, string $section): array
    {
        Access::require($user, 'view_schedule');
        $input = ['week' => request('week', now(LocalTime::zone())->startOfWeek(CarbonImmutable::SATURDAY)->format('Y-m-d')), 'employee_filter' => request('employee_filter')];
        validator($input, ['week' => 'required|date_format:Y-m-d', 'employee_filter' => 'nullable|integer|exists:employees,id'])->validate();
        $week = CarbonImmutable::parse($input['week'], LocalTime::zone())->startOfWeek(CarbonImmutable::SATURDAY);
        $end = $week->addWeek();
        $startUtc = $week->utc()->format('Y-m-d H:i:s');
        $endUtc = $end->utc()->format('Y-m-d H:i:s');
        $canPlan = Access::allows($user, 'schedule');
        $employeeId = $canPlan ? ($input['employee_filter'] ? (int) $input['employee_filter'] : null) : (int) (DB::table('employees')->where('user_id', $user->id)->where('active', 1)->value('id') ?? 0);
        $employees = DB::table('employees')->when($employeeId !== null, fn ($q) => $q->where('id', $employeeId))->orderBy('name')->get();
        $schedules = DB::table('schedule_entries as s')->join('employees as e', 'e.id', '=', 's.employee_id')
            ->where('s.starts_at', '<', $endUtc)->where('s.ends_at', '>', $startUtc)
            ->when($employeeId !== null, fn ($q) => $q->where('s.employee_id', $employeeId))
            ->when(! $canPlan, fn ($q) => $q->where('s.status', 'published'))
            ->select('s.*', 'e.name as employee_name')->orderBy('s.starts_at')->get();
        $days = [];
        for ($day = 0; $day < 7; $day++) {
            $date = $week->addDays($day);
            $days[] = ['date' => $date->format('Y-m-d'), 'label' => $date->locale(app()->getLocale())->translatedFormat('l'), 'short' => $date->format('d/m'), 'start' => $date->utc()->timestamp, 'end' => $date->addDay()->utc()->timestamp, 'today' => $date->isSameDay(now(LocalTime::zone())), 'ticks' => array_map(fn ($part) => $part === 4 ? '24:00' : CarbonImmutable::createFromTimestamp($date->utc()->timestamp + (int) (($date->addDay()->utc()->timestamp - $date->utc()->timestamp) * $part / 4), LocalTime::zone())->format('H:i'), range(0, 4))];
        }

        return ['week' => $week->format('Y-m-d'), 'week_end' => $end->subDay()->format('Y-m-d'), 'previous_week' => $week->subWeek()->format('Y-m-d'), 'next_week' => $end->format('Y-m-d'), 'days' => $days, 'schedules' => $schedules, 'planner_employees' => $employees, 'selected_employee' => $employeeId, 'timezone' => LocalTime::zone()];
    }

    /** @param array{start: int, end: int} $day
     * @return array{left: float, width: float, start: string, end: string, continues_before: bool, continues_after: bool}|null
     */
    public static function segment(string $start, ?string $end, array $day): ?array
    {
        $from = CarbonImmutable::parse($start, 'UTC')->timestamp;
        $until = $end ? CarbonImmutable::parse($end, 'UTC')->timestamp : max($from + 1, now('UTC')->timestamp);
        $left = max($day['start'], $from);
        $right = min($day['end'], $until);
        if ($right <= $left) {
            return null;
        }
        $seconds = $day['end'] - $day['start'];

        return ['left' => 100 * ($left - $day['start']) / $seconds, 'width' => 100 * ($right - $left) / $seconds, 'start' => CarbonImmutable::createFromTimestamp($left, LocalTime::zone())->format('H:i'), 'end' => $right === $day['end'] ? '24:00' : CarbonImmutable::createFromTimestamp($right, LocalTime::zone())->format('H:i'), 'continues_before' => $from < $day['start'], 'continues_after' => $until > $day['end']];
    }
}
