<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Attendance extends CommerceAction
{
    public function login(): void
    {
        if (! $this->actor->active) {
            return;
        }
        WriteTransaction::run(function (): void {
            DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => 'auth.login', 'entity_type' => 'users', 'entity_id' => $this->actor->id, 'posted_at' => Operations::now()]);
        });
    }

    public static function canClockIn(?User $user): bool
    {
        if (! $user?->active) {
            return false;
        }

        return DB::table('employees as e')->where('e.user_id', $user->id)->where('e.active', 1)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('attendance_intervals as a')->whereColumn('a.employee_id', 'e.id')->whereNull('a.effective_out'))->exists();
    }

    public function clockIn(): int
    {
        $employee = Access::employee($this->actor);

        return WriteTransaction::run(function () use ($employee): int {
            $open = DB::table('attendance_intervals')->where('employee_id', $employee->id)->whereNull('effective_out')->first();
            if ($open) {
                return $open->id;
            }
            $time = Operations::now();
            $id = DB::table('attendance_intervals')->insertGetId(['employee_id' => $employee->id, 'original_in' => $time, 'effective_in' => $time, 'in_key' => (string) Str::uuid()]);
            $this->audit('attendance.in', $id, null, ['effective_in' => $time]);

            return $id;
        });
    }

    public function clockOut(): int
    {
        $employee = Access::employee($this->actor);

        return WriteTransaction::run(function () use ($employee): int {
            $open = DB::table('attendance_intervals')->where('employee_id', $employee->id)->whereNull('effective_out')->first();
            $this->check($open !== null, 'Record your arrival first.');
            $time = Operations::now();
            $this->check($time > $open->effective_in, 'Departure must be after arrival.');
            DB::table('attendance_intervals')->where('id', $open->id)->update(['original_out' => $time, 'effective_out' => $time, 'out_key' => (string) Str::uuid()]);
            $this->audit('attendance.out', $open->id, $open, ['effective_out' => $time]);

            return $open->id;
        });
    }

    public function correct(int $id, array $data): int
    {
        Access::require($this->actor, 'approve');
        validator($data, ['effective_in' => 'required|string', 'effective_out' => 'nullable|string', 'in_offset' => 'nullable|string', 'out_offset' => 'nullable|string'])->validate();
        $reason = $this->reason($data);

        return WriteTransaction::run(function () use ($id, $data, $reason): int {
            $before = $this->record('attendance_intervals', $id);
            $in = LocalTime::utc($data['effective_in'], $data['in_offset'] ?? null);
            $out = ! empty($data['effective_out']) ? LocalTime::utc($data['effective_out'], $data['out_offset'] ?? null) : null;
            $this->check($in <= Operations::now() && ($out === null || ($out > $in && $out <= Operations::now())), 'Attendance times must be in the past and departure must follow arrival.');
            $this->check($before->effective_out === null || $out !== null, 'A closed attendance record needs a departure time.');
            $overlap = DB::table('attendance_intervals')->where('employee_id', $before->employee_id)->where('id', '!=', $id)->when($out, fn ($q) => $q->where('effective_in', '<', $out))->where(fn ($q) => $q->whereNull('effective_out')->orWhere('effective_out', '>', $in))->exists();
            $this->check(! $overlap, 'Attendance overlaps another interval.');
            $after = ['effective_in' => $in, 'effective_out' => $out];
            DB::table('attendance_intervals')->where('id', $id)->update($after);
            $this->audit('attendance.corrected', $id, $before, $after, $reason);

            return $id;
        });
    }

    private function audit(string $action, int $id, mixed $before, array $after, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => 'attendance_intervals', 'entity_id' => $id, 'reason' => $reason, 'before_json' => $before ? json_encode($before) : null, 'after_json' => json_encode($after), 'posted_at' => Operations::now()]);
    }

    /** @return array<string, mixed> */
    public static function data(User $user): array
    {
        Access::require($user, 'view_schedule');
        $manager = $user->canDo('approve');
        $employee = DB::table('employees')->where('user_id', $user->id)->where('active', 1)->first();
        $attendance = DB::table('attendance_intervals as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->when(! $manager, fn ($q) => $q->where('e.user_id', $user->id))->select('a.*', 'e.name as employee_name')->orderByDesc('a.effective_in')->paginate(20, ['*'], 'attendance_page')->withQueryString();
        $logins = DB::table('audit_events as a')->join('users as u', 'u.id', '=', 'a.actor_id')->where('a.action', 'auth.login')->when(! $manager, fn ($q) => $q->where('u.id', $user->id))->select('a.posted_at', 'u.name')->orderByDesc('a.id')->paginate(20, ['*'], 'login_page')->withQueryString();
        $open = $employee ? DB::table('attendance_intervals')->where('employee_id', $employee->id)->whereNull('effective_out')->first() : null;

        return compact('user', 'manager', 'employee', 'attendance', 'logins', 'open');
    }
}
