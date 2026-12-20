<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

final class Ledger
{
    private static function linesForOrders(array $ids, ?string $cutoff): array
    {
        $lines = DB::table('order_lines')->whereIn('order_id', $ids)->when($cutoff, fn ($q) => $q->where(fn ($q) => $q->whereNull('issued_at')->orWhere('issued_at', '<=', $cutoff)))->orderBy('sequence')->get();
        if ($lines->isEmpty()) {
            return [];
        }
        $lineIds = $lines->pluck('id')->all();
        $credits = DB::table('credits')->whereIn('line_id', $lineIds)->when($cutoff, fn ($q) => $q->where('posted_at', '<=', $cutoff))->groupBy('line_id')->selectRaw('line_id,SUM(amount) amount')->get()->pluck('amount', 'line_id');
        $receipts = DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')->whereIn('a.line_id', $lineIds)->when($cutoff, fn ($q) => $q->where('p.posted_at', '<=', $cutoff))->groupBy('a.line_id')->selectRaw('a.line_id,SUM(a.amount) amount')->get()->pluck('amount', 'line_id');
        $refunds = DB::table('refund_allocations as a')->join('refunds as r', 'r.id', '=', 'a.refund_id')->join('payment_allocations as p', 'p.id', '=', 'a.allocation_id')->whereIn('p.line_id', $lineIds)->when($cutoff, fn ($q) => $q->where('r.posted_at', '<=', $cutoff))->groupBy('p.line_id')->selectRaw('p.line_id,SUM(a.amount) amount')->get()->pluck('amount', 'line_id');
        $result = [];
        foreach ($lines as $line) {
            if ($cutoff) {
                if (($line->completed_at && $line->completed_at > $cutoff) || ($line->canceled_at && $line->canceled_at > $cutoff)) {
                    $line->state = $line->started_at && $line->started_at <= $cutoff ? 'in_progress' : 'pending';
                } elseif ($line->started_at && $line->started_at > $cutoff) {
                    $line->state = 'pending';
                }
            }
            $line->credits = (int) ($credits[$line->id] ?? 0);
            $line->charge = $line->quoted - $line->credits;
            $line->receipts = (int) ($receipts[$line->id] ?? 0);
            $line->refunds = (int) ($refunds[$line->id] ?? 0);
            $line->retained = $line->receipts - $line->refunds;
            $line->due = max(0, $line->charge - $line->retained);
            $line->refund_due = max(0, $line->retained - $line->charge);
            $result[$line->order_id][] = $line;
        }

        return $result;
    }

    public static function lines(int $orderId, ?string $cutoff = null): array
    {
        return self::linesForOrders([$orderId], $cutoff)[$orderId] ?? [];
    }

    private static function totals(array $lines): array
    {
        $totals = array_fill_keys(['quoted', 'credits', 'charge', 'receipts', 'refunds', 'retained', 'due', 'refund_due'], 0);
        foreach ($lines as $line) {
            foreach ($totals as $key => $value) {
                $totals[$key] += $line->$key;
            }
        }
        $states = array_column($lines, 'state');
        $totals['delivery'] = ! $states ? 'pending' : (count(array_diff($states, ['canceled'])) === 0 ? 'canceled' : (count(array_diff($states, ['completed', 'canceled'])) === 0 ? 'completed' : (array_intersect($states, ['in_progress', 'completed']) ? 'in_progress' : 'pending')));
        $totals['payment'] = $totals['refund_due'] > 0 ? 'refund_due' : ($totals['due'] === 0 ? 'paid' : ($totals['retained'] === 0 ? 'unpaid' : 'partial'));

        return $totals + ['lines' => $lines];
    }

    public static function order(int $id, ?string $cutoff = null): array
    {
        return self::totals(self::lines($id, $cutoff));
    }

    public static function orders(array $ids, ?string $cutoff = null): array
    {
        $lines = self::linesForOrders($ids, $cutoff);
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = self::totals($lines[$id] ?? []);
        }

        return $result;
    }

    public static function expected(int $sessionId): int
    {
        $session = DB::table('cash_sessions')->find($sessionId);
        abort_unless($session, 404);

        return $session->opening_float + (int) DB::table('cash_movements')->where('session_id', $sessionId)->selectRaw('COALESCE(SUM(direction*amount),0) AS net')->value('net');
    }
}
