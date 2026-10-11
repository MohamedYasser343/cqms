<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

final class Reporting
{
    public static function financial(string $start, string $end): array
    {
        $payments = DB::table('payments')->whereBetween('posted_at', [$start, $end]);
        $refunds = DB::table('refunds')->whereBetween('posted_at', [$start, $end]);
        $gross = (int) (clone $payments)->sum('amount');
        $returned = (int) (clone $refunds)->sum('amount');
        $methods = DB::table('payment_methods')->get()->map(function ($method) use ($start, $end) {
            $p = (int) DB::table('payments')->where('method_id', $method->id)->whereBetween('posted_at', [$start, $end])->sum('amount');
            $r = (int) DB::table('refunds')->where('method_id', $method->id)->whereBetween('posted_at', [$start, $end])->sum('amount');

            return ['method' => $method->name, 'gross' => $p, 'refunds' => $r, 'net' => $p - $r];
        })->all();
        $delivered = (int) DB::table('order_lines')->where('state', 'completed')->whereBetween('completed_at', [$start, $end])->sum('quoted');
        $credits = (int) DB::table('credits as c')->join('order_lines as l', 'l.id', '=', 'c.line_id')->where('l.state', 'completed')->whereBetween('l.completed_at', [$start, $end])->where('c.posted_at', '<=', $end)->sum('c.amount');

        return ['gross' => $gross, 'refunds' => $returned, 'net' => $gross - $returned, 'delivered' => $delivered - $credits, 'methods' => $methods];
    }

    public static function breakdowns(string $start, string $end): array
    {
        $collections = DB::select('SELECT u.name cashier, m.name method, s.reference session, SUM(t.gross) gross, SUM(t.refunds) refunds, SUM(t.gross-t.refunds) net FROM (SELECT actor_id,method_id,session_id,amount gross,0 refunds FROM payments WHERE posted_at BETWEEN ? AND ? UNION ALL SELECT actor_id,method_id,session_id,0 gross,amount refunds FROM refunds WHERE posted_at BETWEEN ? AND ?) t JOIN users u ON u.id=t.actor_id JOIN payment_methods m ON m.id=t.method_id LEFT JOIN cash_sessions s ON s.id=t.session_id GROUP BY t.actor_id,t.method_id,t.session_id', [$start, $end, $start, $end]);
        $delivery = DB::select("SELECT l.name service,e.name employee,COUNT(*) units,SUM(l.quoted-COALESCE(c.amount,0)) value FROM order_lines l LEFT JOIN employees e ON e.id=l.employee_id LEFT JOIN (SELECT line_id,SUM(amount) amount FROM credits WHERE posted_at<=? GROUP BY line_id) c ON c.line_id=l.id WHERE l.state='completed' AND l.completed_at BETWEEN ? AND ? GROUP BY l.service_id,l.name,l.employee_id", [$end, $start, $end]);
        $beforeDelivery = (int) DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')->join('order_lines as l', 'l.id', '=', 'a.line_id')->whereBetween('p.posted_at', [$start, $end])->where(fn ($q) => $q->whereIn('a.delivery_state', ['pending', 'in_progress'])->orWhere(fn ($legacy) => $legacy->whereNull('a.delivery_state')->where(fn ($time) => $time->whereNull('l.completed_at')->orWhereColumn('p.posted_at', '<', 'l.completed_at'))))->sum('a.amount');
        $cash = DB::table('cash_sessions as s')->join('users as u', 'u.id', '=', 's.cashier_id')->whereBetween('s.opened_at', [$start, $end])->select('s.*', 'u.name as cashier')->orderByDesc('s.id')->limit(50)->get();

        return compact('collections', 'delivery', 'beforeDelivery', 'cash');
    }

    public static function balances(): array
    {
        $row = DB::selectOne(<<<'SQL'
WITH credit AS (SELECT line_id,SUM(amount) amount FROM credits GROUP BY line_id),
receipt AS (SELECT line_id,SUM(amount) amount FROM payment_allocations GROUP BY line_id),
returned AS (SELECT a.line_id,SUM(r.amount) amount FROM refund_allocations r JOIN payment_allocations a ON a.id=r.allocation_id GROUP BY a.line_id),
line_balance AS (SELECT l.quoted-COALESCE(c.amount,0) charge,COALESCE(p.amount,0)-COALESCE(r.amount,0) retained,COALESCE(p.amount,0) receipts FROM order_lines l JOIN orders o ON o.id=l.order_id LEFT JOIN credit c ON c.line_id=l.id LEFT JOIN receipt p ON p.line_id=l.id LEFT JOIN returned r ON r.line_id=l.id WHERE o.lifecycle IN ('issued','closed'))
SELECT COALESCE(SUM(charge),0) charge,COALESCE(SUM(receipts),0) receipts,COALESCE(SUM(retained),0) retained,COALESCE(SUM(MAX(charge-retained,0)),0) due,COALESCE(SUM(MAX(retained-charge,0)),0) refund_due FROM line_balance
SQL);

        return array_map('intval', (array) $row);
    }

    public static function filters(): array
    {
        $from = request('from', now(LocalTime::zone())->startOfMonth()->format('Y-m-d'));
        $to = request('to', now(LocalTime::zone())->format('Y-m-d'));
        validator(['from' => $from, 'to' => $to], ['from' => 'date_format:Y-m-d', 'to' => 'date_format:Y-m-d|after_or_equal:from'])->validate();
        $start = LocalTime::dayStartUtc($from);
        $end = LocalTime::dayStartUtc(date('Y-m-d', strtotime($to.' +1 day')));
        $end = gmdate('Y-m-d H:i:s', strtotime($end.' UTC') - 1);

        return ['from' => $from, 'to' => $to, 'start' => $start, 'end' => $end];
    }

    public static function safeCsv(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $s = (string) $value;

        return preg_match('/^[\s]*[=+@\-\t\r]/u', $s) ? "'".$s : $s;
    }
}
