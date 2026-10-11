<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Staffing
{
    public function __construct(private User $actor) {}

    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['operation' => __($message)]);
        }
    }

    private function reason(array $data): string
    {
        $r = trim($data['reason'] ?? '');
        $this->check(strlen($r) >= 3, 'A meaningful reason is required.');

        return $r;
    }

    private function record(string $table, int $id): object
    {
        $r = DB::table($table)->find($id);
        abort_unless($r, 404);

        return $r;
    }

    private function audit(string $action, string $table, int $id, string $reason = '', mixed $before = null, mixed $after = null): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => $table, 'entity_id' => $id, 'reason' => $reason, 'before_json' => $before ? json_encode($before) : null, 'after_json' => $after ? json_encode($after) : null, 'posted_at' => Operations::now()]);
    }

    public function template(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'schedule');
        validator($data, ['name' => 'required|string|max:100', 'start_time' => 'required|date_format:H:i', 'end_time' => 'required|date_format:H:i', 'overnight' => 'required|boolean', 'break_minutes' => 'required|integer|min:0|max:1440'])->validate();

        return WriteTransaction::run(function () use ($data, $id) {
            $this->check(! DB::table('shift_templates')->where('name', $data['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(), 'Template name already exists.');
            $minutes = (strtotime($data['end_time']) - strtotime($data['start_time'])) / 60 + ($data['overnight'] ? 1440 : 0);
            $this->check($minutes > 0 && $minutes <= 1440 && $data['break_minutes'] < $minutes, 'Template duration and break are invalid.');
            $row = array_intersect_key($data, array_flip(['name', 'start_time', 'end_time', 'overnight', 'break_minutes']));
            $before = $id ? $this->record('shift_templates', $id) : null;
            if ($id) {
                DB::table('shift_templates')->where('id', $id)->update($row);
            } else {
                $id = DB::table('shift_templates')->insertGetId($row);
            }$this->audit('template.saved', 'shift_templates', $id, '', $before, $row);

            return $id;
        });
    }

    private function overlap(int $employeeId, string $start, ?string $end, ?int $exclude = null, string $table = 'schedule_entries'): bool
    {
        $attendance = $table === 'attendance_intervals';
        $startField = $attendance ? 'effective_in' : 'starts_at';
        $endField = $attendance ? 'effective_out' : 'ends_at';

        return DB::table($table)->where('employee_id', $employeeId)->when(! $attendance, fn ($q) => $q->where('status', '!=', 'canceled'))->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))->where($startField, '<', $end ?? '9999-12-31 23:59:59')->where(fn ($q) => $q->whereNull($endField)->orWhere($endField, '>', $start))->exists();
    }

    public function schedule(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'schedule');

        return WriteTransaction::run(function () use ($data, $id) {
            $e = $this->record('employees', (int) $data['employee_id']);
            $this->check((bool) $e->active, 'Employee is inactive.');
            $start = LocalTime::utc($data['starts_at'], $data['start_offset'] ?? null);
            $end = LocalTime::utc($data['ends_at'], $data['end_offset'] ?? null);
            $reason = $this->reason($data);
            $break = (int) ($data['break_minutes'] ?? 0);
            $status = $data['status'] ?? 'draft';
            $this->check(in_array($status, ['draft', 'published', 'canceled']), 'Invalid schedule status.');
            $this->check($end > $start && $break >= 0 && $break < (strtotime($end) - strtotime($start)) / 60, 'Schedule timing or planned break is invalid.');
            if ($status !== 'canceled') {
                $this->check(! $this->overlap($e->id, $start, $end, $id), 'Schedule overlaps another active assignment.');
            }
            $before = $id ? $this->record('schedule_entries', $id) : null;
            $row = ['employee_id' => $e->id, 'starts_at' => $start, 'ends_at' => $end, 'break_minutes' => $break, 'status' => $status, 'reason' => $reason, 'actor_id' => $this->actor->id, 'published_at' => $status === 'published' ? Operations::now() : null, 'template_id' => $data['template_id'] ?? null];
            if ($id) {
                DB::table('schedule_entries')->where('id', $id)->update($row);
            } else {
                $id = DB::table('schedule_entries')->insertGetId($row + ['fingerprint' => $data['fingerprint'] ?? null]);
            }$this->audit('schedule.saved', 'schedule_entries', $id, $reason, $before, $row);

            return $id;
        });
    }

    public function generate(array $data): array
    {
        Access::require($this->actor, 'schedule');
        validator($data, ['template_id' => 'required|integer', 'employee_ids' => 'required|array|min:1', 'dates' => 'required|array|min:1', 'dates.*' => 'required|date_format:Y-m-d'])->validate();

        return WriteTransaction::run(function () use ($data) {
            $template = $this->record('shift_templates', (int) $data['template_id']);
            $this->check((bool) $template->active, 'Template is inactive.');
            $ids = [];
            foreach ($data['employee_ids'] as $employeeId) {
                foreach ($data['dates'] as $date) {
                    $fingerprint = hash('sha256', "{$employeeId}:{$template->id}:{$date}");
                    $existing = DB::table('schedule_entries')->where('fingerprint', $fingerprint)->first();
                    if ($existing) {
                        $ids[] = $existing->id;

                        continue;
                    }$endDate = $template->overnight ? date('Y-m-d', strtotime($date.' +1 day')) : $date;
                    $ids[] = $this->schedule(['employee_id' => $employeeId, 'template_id' => $template->id, 'starts_at' => $date.' '.$template->start_time, 'ends_at' => $endDate.' '.$template->end_time, 'break_minutes' => $template->break_minutes, 'reason' => 'Generated from '.$template->name, 'status' => 'draft', 'fingerprint' => $fingerprint, 'start_offset' => $data['start_offset'] ?? null, 'end_offset' => $data['end_offset'] ?? null]);
                }
            }

            return $ids;
        });
    }

    public function publish(array $ids): array
    {
        Access::require($this->actor, 'schedule');

        return WriteTransaction::run(function () use ($ids) {
            foreach ($ids as $id) {
                $s = $this->record('schedule_entries', (int) $id);
                $this->check($s->status === 'draft', 'Only draft entries may be published.');
                $this->check(! $this->overlap($s->employee_id, $s->starts_at, $s->ends_at, $s->id), 'Schedule now overlaps another assignment.');
                DB::table('schedule_entries')->where('id', $id)->update(['status' => 'published', 'published_at' => Operations::now()]);
                $this->audit('schedule.published', 'schedule_entries', (int) $id, $s->reason);
            }

            return $ids;
        });
    }

    public function clock(string $action, array $data): int
    {
        Access::require($this->actor, 'attendance');
        $e = Access::employee($this->actor);
        $key = $data['request_key'] ?? '';
        $this->check(is_string($key) && strlen($key) >= 16, 'A request key is required.');
        $this->check(! isset($data['time']) && ! isset($data['effective_in']) && ! isset($data['effective_out']), 'Self clock events use server time.');

        return WriteTransaction::run(function () use ($e, $action, $key) {
            $this->check(in_array($action, ['in', 'out']), 'Invalid clock action.');
            $existing = DB::table('attendance_intervals')->where($action === 'in' ? 'in_key' : 'out_key', $key)->first();
            if ($existing) {
                $this->check($existing->employee_id === $e->id, 'Request key belongs to another employee.');

                return $existing->id;
            }$open = DB::table('attendance_intervals')->where('employee_id', $e->id)->whereNull('effective_out')->first();
            $now = Operations::now();
            if ($action === 'in') {
                if ($open) {
                    return $open->id;
                }$this->check(! $this->overlap($e->id, $now, null, null, 'attendance_intervals'), 'Clock-in would overlap recorded attendance.');
                $matches = DB::table('schedule_entries')->where('employee_id', $e->id)->where('status', 'published')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->get();
                $flags = $matches->count() === 1 ? [] : ['unscheduled'];
                $id = DB::table('attendance_intervals')->insertGetId(['employee_id' => $e->id, 'original_in' => $now, 'effective_in' => $now, 'schedule_id' => $matches->count() === 1 ? $matches->first()->id : null, 'flags' => json_encode($flags), 'in_key' => $key]);
            } else {
                $this->check((bool) $open, 'There is no open attendance interval.');
                $this->check($now > $open->effective_in, 'Clock-out must be after clock-in.');
                $id = $open->id;
                DB::table('attendance_intervals')->where('id', $id)->update(['original_out' => $now, 'effective_out' => $now, 'out_key' => $key]);
            }
            $this->audit('clock.'.$action, 'attendance_intervals', $id);

            return $id;
        });
    }

    public function correction(int $intervalId, array $data): int
    {
        Access::require($this->actor, 'attendance');

        return WriteTransaction::run(function () use ($intervalId, $data) {
            $a = $this->record('attendance_intervals', $intervalId);
            Access::ownEmployee($this->actor, $a->employee_id);
            $start = LocalTime::utc($data['requested_in'], $data['start_offset'] ?? null);
            $end = LocalTime::utc($data['requested_out'], $data['end_offset'] ?? null);
            $this->check($end > $start && $end <= Operations::now(), 'Correction must be positive and cannot end in the future.');
            $reason = $this->reason($data);
            $id = DB::table('attendance_corrections')->insertGetId(['interval_id' => $intervalId, 'requested_in' => $start, 'requested_out' => $end, 'reason' => $reason, 'requested_by' => $this->actor->id, 'created_at' => Operations::now()]);
            $this->audit('attendance.correction_requested', 'attendance_corrections', $id, $reason);

            return $id;
        });
    }

    public function reviewCorrection(int $id, string $action, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $action, $data) {
            $c = $this->record('attendance_corrections', $id);
            $a = $this->record('attendance_intervals', $c->interval_id);
            $this->check($c->status === 'requested', 'Correction was already reviewed.');
            $this->check(in_array($action, ['approve', 'reject']), 'Invalid review action.');
            $reason = $this->reason($data);
            if ($action === 'approve') {
                $this->check($c->requested_out > $c->requested_in && $c->requested_out <= Operations::now(), 'Correction has invalid or future times.');
                $this->check(! $this->overlap($a->employee_id, $c->requested_in, $c->requested_out, $a->id, 'attendance_intervals'), 'Correction overlaps another effective interval.');
                DB::table('attendance_intervals')->where('id', $a->id)->update(['effective_in' => $c->requested_in, 'effective_out' => $c->requested_out]);
            }
            DB::table('attendance_corrections')->where('id', $id)->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $this->actor->id, 'reviewed_at' => Operations::now(), 'previous_in' => $a->effective_in, 'previous_out' => $a->effective_out]);
            $this->audit('attendance.correction_'.$action, 'attendance_corrections', $id, $reason, $a, ['in' => $c->requested_in, 'out' => $c->requested_out]);

            return $id;
        });
    }

    public static function hours(int $employeeId, string $start, string $end, bool $exceptions = false): array
    {
        // Whole intervals are attributed to their business-local start date, including overnight work.
        $schedules = DB::table('schedule_entries')->where('employee_id', $employeeId)->where('status', 'published')->get();
        $attendance = DB::table('attendance_intervals')->where('employee_id', $employeeId)->whereBetween('effective_in', [$start, $end])->get();
        $planned = 0;
        $actual = 0;
        $outside = 0;
        $open = 0;
        $unscheduled = 0;
        $early = 0;
        $lateArrival = 0;
        $lateFinish = 0;
        foreach ($schedules as $s) {
            if ($s->starts_at >= $start && $s->starts_at <= $end) {
                $planned += (strtotime($s->ends_at) - strtotime($s->starts_at)) / 60 - $s->break_minutes;
            }
        }
        foreach ($attendance as $a) {
            if (! $a->effective_out) {
                $open++;

                continue;
            }$seconds = strtotime($a->effective_out) - strtotime($a->effective_in);
            $actual += $seconds / 60;
            $overlap = 0;
            foreach ($schedules as $s) {
                $overlap += max(0, min(strtotime($a->effective_out), strtotime($s->ends_at)) - max(strtotime($a->effective_in), strtotime($s->starts_at)));
            }$outside += max(0, $seconds - $overlap) / 60;
            if ($overlap === 0) {
                $unscheduled += $seconds / 60;
            }
        }
        foreach ($schedules as $s) {
            if ($s->starts_at < $start || $s->starts_at > $end) {
                continue;
            }$matches = $attendance->filter(fn ($a) => $a->effective_out && $a->effective_in < $s->ends_at && $a->effective_out > $s->starts_at);
            if ($matches->isEmpty()) {
                continue;
            }$first = $matches->min('effective_in');
            $last = $matches->max('effective_out');
            $early += max(0, strtotime($s->starts_at) - strtotime($first)) / 60;
            $lateArrival += max(0, strtotime($first) - strtotime($s->starts_at)) / 60;
            $lateFinish += max(0, strtotime($last) - strtotime($s->ends_at)) / 60;
        }
        $result = ['planned' => $planned, 'actual' => $actual, 'outside' => $outside, 'difference' => $actual - $planned, 'open' => $open];

        return $exceptions ? $result + ['early' => $early, 'late_arrival' => $lateArrival, 'late_finish' => $lateFinish, 'unscheduled' => $unscheduled] : $result;
    }
}
