<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

final class CommerceSettlement extends CommerceAction
{
    public function post(string $type, int $documentId, int $direction, array $data, array $balance, bool $refund = false): int
    {
        if ($refund && ! isset($data['method_id'])) {
            $data['method_id'] = $this->record('commerce_settlements', (int) ($data['payment_id'] ?? 0))->method_id;
        }
        validator($data, ['amount' => 'required|integer|min:1|max:100000000000', 'method_id' => 'required|integer', 'tendered' => 'nullable|integer|min:0|max:100000000000', 'external_reference' => 'nullable|string|max:160'])->validate();
        $amount = (int) $data['amount'];
        $this->check($amount <= $balance[$refund ? 'refund_due' : 'due'], $refund ? 'The refund exceeds the amount currently owed back.' : 'The payment exceeds the remaining balance.');
        $method = $this->record('payment_methods', (int) $data['method_id']);
        $this->check((bool) $method->active, 'Choose an active payment method.');
        $this->check(! $method->reference_required || ! empty(trim($data['external_reference'] ?? '')), 'Enter the external payment reference.');
        $original = null;
        $reason = null;
        if ($refund) {
            $reason = $this->reason($data);
            $original = $this->record('commerce_settlements', (int) ($data['payment_id'] ?? 0));
            $this->check($original->document_type === $type && $original->document_id === $documentId && $original->direction === -$direction && $original->original_id === null && $original->method_id === $method->id, 'Choose an original payment from this document and use its original payment method.');
            $already = (int) DB::table('commerce_settlements')->where('original_id', $original->id)->sum('amount');
            $this->check($amount + $already <= $original->amount, 'The refund exceeds the original payment still available.');
        }
        $movement = null;
        $tender = null;
        $change = null;
        $reference = Operations::reference($type === 'sale' ? ($refund ? 'PRF' : 'PRC') : ($refund ? 'SRF' : 'SPY'));
        if ($method->kind === 'cash' && $type === 'sale') {
            Access::require($this->actor, 'cash');
            $session = DB::table('cash_sessions')->where('cashier_id', $this->actor->id)->whereNull('closed_at')->first();
            $this->check((bool) $session, 'Open your own cash session before posting cash.');
            $this->check($direction === 1 || Ledger::expected($session->id) >= $amount, 'The drawer does not contain enough cash for this payment.');
            if ($type === 'sale' && ! $refund) {
                $tender = (int) ($data['tendered'] ?? $amount);
                $this->check($tender >= $amount, 'Cash tender is below payment.');
                $change = $tender - $amount;
            }
            $movement = DB::table('cash_movements')->insertGetId(['session_id' => $session->id, 'kind' => $direction === 1 ? 'paid_in' : 'paid_out', 'direction' => $direction, 'amount' => $amount, 'category' => $type === 'sale' ? 'product_sales' : 'supplier_payments', 'reason' => $reference, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()]);
        }
        $snapshot = $balance;
        if ($refund) {
            $snapshot['net_paid'] -= $amount;
        } else {
            $snapshot['net_paid'] += $amount;
        }
        $snapshot['due'] = max(0, $snapshot['charge'] - $snapshot['net_paid']);
        $snapshot['refund_due'] = max(0, $snapshot['net_paid'] - $snapshot['charge']);

        return DB::table('commerce_settlements')->insertGetId(['reference' => $reference, 'document_type' => $type, 'document_id' => $documentId, 'direction' => $direction, 'amount' => $amount, 'method_id' => $method->id, 'movement_id' => $movement, 'original_id' => $original?->id, 'tendered' => $tender, 'change' => $change, 'external_reference' => $data['external_reference'] ?? null, 'reason' => $reason, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now(), 'snapshot' => json_encode($snapshot)]);
    }
}
