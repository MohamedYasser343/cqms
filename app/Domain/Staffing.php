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

    private function record(string $table, int $id): object
    {
        $r = DB::table($table)->where('id', $id)->first();
        abort_if($r === null, 404);

        return $r;
    }

    private function audit(string $action, string $table, int $id, string $reason = '', mixed $before = null, mixed $after = null): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => $table, 'entity_id' => $id, 'reason' => $reason, 'before_json' => $before ? json_encode($before) : null, 'after_json' => $after ? json_encode($after) : null, 'posted_at' => Operations::now()]);
    }

    private function overlap(int $employeeId, string $start, string $end, ?int $exclude = null): bool
    {
        return DB::table('schedule_entries')->where('employee_id', $employeeId)->where('status', '!=', 'canceled')->when($exclude, fn ($query) => $query->where('id', '!=', $exclude))->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
    }

    public function schedule(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'schedule');

        validator($data, ['employee_id' => 'required|integer|exists:employees,id', 'starts_at' => 'required|string', 'ends_at' => 'required|string', 'start_offset' => 'nullable|string', 'end_offset' => 'nullable|string'])->validate();

        return WriteTransaction::run(function () use ($data, $id) {
            $e = $this->record('employees', (int) $data['employee_id']);
            $this->check((bool) $e->active, 'Employee is inactive.');
            $start = LocalTime::utc($data['starts_at'], $data['start_offset'] ?? null);
            $end = LocalTime::utc($data['ends_at'], $data['end_offset'] ?? null);
            $this->check($end > $start, 'Schedule end must be after its start.');
            $this->check(! $this->overlap($e->id, $start, $end, $id), 'Schedule overlaps another active assignment.');
            $before = $id ? $this->record('schedule_entries', $id) : null;
            $row = ['employee_id' => $e->id, 'starts_at' => $start, 'ends_at' => $end, 'status' => 'published', 'reason' => '', 'actor_id' => $this->actor->id, 'published_at' => Operations::now()];
            if ($id) {
                DB::table('schedule_entries')->where('id', $id)->update($row);
            } else {
                $id = DB::table('schedule_entries')->insertGetId($row);
            }$this->audit('schedule.saved', 'schedule_entries', $id, '', $before, $row);

            return $id;
        });
    }

    public function cancel(int $id): int
    {
        Access::require($this->actor, 'schedule');

        return WriteTransaction::run(function () use ($id) {
            $before = $this->record('schedule_entries', $id);
            DB::table('schedule_entries')->where('id', $id)->update(['status' => 'canceled', 'actor_id' => $this->actor->id]);
            $this->audit('schedule.canceled', 'schedule_entries', $id, '', $before, ['status' => 'canceled']);

            return $id;
        });
    }
}
