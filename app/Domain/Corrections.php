<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Corrections
{
    public function __construct(private User $actor) {}

    public static function pendingReviewCount(): int
    {
        return DB::table('financial_requests')->where('status', 'requested')->count()
            + DB::table('financial_corrections')->where('kind', 'note')->where('status', 'requested')->count();
    }

    private function reason(array $data): string
    {
        $reason = trim($data['reason'] ?? '');
        if (strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => __('A meaningful reason is required.')]);
        }

        return $reason;
    }

    private function audit(string $action, string $table, int $id, string $reason): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => $table, 'entity_id' => $id, 'reason' => $reason, 'posted_at' => Operations::now()]);
    }

    public function request(int $lineId, array $data): int
    {
        abort_unless(Access::allows($this->actor, 'orders') || Access::allows($this->actor, 'work'), 403);
        validator($data, ['kind' => 'required|in:credit,cancel', 'amount' => 'nullable|integer|min:1|max:100000000000'])->validate();

        return WriteTransaction::run(function () use ($lineId, $data) {
            $line = DB::table('order_lines')->where('id', $lineId)->first();
            abort_if($line === null, 404);
            if (! Access::allows($this->actor, 'orders')) {
                abort_unless($line->employee_id === Access::employee($this->actor)->id, 403);
            }if (DB::table('orders')->where('id', $line->order_id)->value('lifecycle') !== 'issued') {
                throw ValidationException::withMessages(['order' => __('Use an issued open order.')]);
            }$reason = $this->reason($data);
            $id = DB::table('financial_requests')->insertGetId(['line_id' => $lineId, 'kind' => $data['kind'], 'amount' => $data['amount'] ?? null, 'reason' => $reason, 'requested_by' => $this->actor->id, 'created_at' => Operations::now()]);
            $this->audit('financial.requested', 'financial_requests', $id, $reason);

            return $id;
        });
    }

    public function review(int $id, string $action, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $action, $data) {
            $request = DB::table('financial_requests')->where('id', $id)->first();
            abort_if($request === null, 404);
            if ($request->status !== 'requested') {
                throw ValidationException::withMessages(['request' => __('This request has already been reviewed.')]);
            }$reason = $this->reason($data);
            if ($action === 'approve') {
                (new Operations($this->actor))->credit($request->line_id, ['amount' => $request->amount, 'reason' => $request->reason.' · Approval: '.$reason], $request->kind === 'cancel');
            }DB::table('financial_requests')->where('id', $id)->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $this->actor->id, 'reviewed_at' => Operations::now()]);
            $this->audit('financial.'.$action, 'financial_requests', $id, $reason);

            return $id;
        });
    }

    public function note(int $paymentId, array $data): int
    {
        Access::require($this->actor, 'orders');

        return WriteTransaction::run(function () use ($paymentId, $data) {
            $payment = DB::table('payments')->where('id', $paymentId)->first();
            abort_if($payment === null, 404);
            $reason = $this->reason($data);
            $id = DB::table('financial_corrections')->insertGetId(['reference' => Operations::reference('COR'), 'order_id' => $payment->order_id, 'payment_id' => $paymentId, 'kind' => 'note', 'reason' => $reason, 'requested_by' => $this->actor->id, 'posted_at' => Operations::now()]);
            $this->audit('correction.note_requested', 'financial_corrections', $id, $reason);

            return $id;
        });
    }

    public function reviewNote(int $id, string $action, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $action, $data) {
            $note = DB::table('financial_corrections')->where('id', $id)->first();
            abort_if($note === null, 404);
            if ($note->kind !== 'note' || $note->status !== 'requested') {
                throw ValidationException::withMessages(['correction' => __('Review a pending correction note.')]);
            }$reason = $this->reason($data);
            DB::table('financial_corrections')->where('id', $id)->update(['status' => $action === 'approve' ? 'noted' : 'rejected', 'approved_by' => $this->actor->id]);
            $this->audit('correction.note_'.$action, 'financial_corrections', $id, $reason);

            return $id;
        });
    }
}
