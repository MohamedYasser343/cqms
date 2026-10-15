<?php

namespace App\Domain;

use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
        $cash = DB::table('cash_sessions as s')->join('users as u', 'u.id', '=', 's.cashier_id')->whereBetween('s.opened_at', [$start, $end])->select('s.*', 'u.name as cashier')->orderByDesc('s.id')->get();

        return compact('collections', 'delivery', 'beforeDelivery', 'cash');
    }

    /** @return array<int, array{id: int, delivery: string, payment: string, due: int, refund_due: int}> */
    public static function orderStates(string $cutoff): array
    {
        $rows = DB::select(<<<'SQL'
WITH credit AS (SELECT line_id,SUM(amount) amount FROM credits WHERE posted_at<=? GROUP BY line_id),
receipt AS (SELECT a.line_id,SUM(a.amount) amount FROM payment_allocations a JOIN payments p ON p.id=a.payment_id WHERE p.posted_at<=? GROUP BY a.line_id),
returned AS (SELECT a.line_id,SUM(r.amount) amount FROM refund_allocations r JOIN refunds f ON f.id=r.refund_id JOIN payment_allocations a ON a.id=r.allocation_id WHERE f.posted_at<=? GROUP BY a.line_id),
lines AS (SELECT l.order_id,l.quoted-COALESCE(c.amount,0) charge,COALESCE(p.amount,0)-COALESCE(r.amount,0) retained,
CASE WHEN l.canceled_at<=? THEN 'canceled' WHEN l.completed_at<=? THEN 'completed' WHEN l.started_at<=? THEN 'in_progress' ELSE 'pending' END state
FROM order_lines l JOIN orders o ON o.id=l.order_id LEFT JOIN credit c ON c.line_id=l.id LEFT JOIN receipt p ON p.line_id=l.id LEFT JOIN returned r ON r.line_id=l.id
WHERE o.issued_at<=? AND (l.issued_at IS NULL OR l.issued_at<=?))
SELECT order_id id,SUM(MAX(charge-retained,0)) due,SUM(MAX(retained-charge,0)) refund_due,SUM(retained) retained,COUNT(*) units,
SUM(state='canceled') canceled,SUM(state IN ('completed','canceled')) final,SUM(state IN ('in_progress','completed')) started FROM lines GROUP BY order_id
SQL, array_fill(0, 8, $cutoff));

        return array_map(fn ($row) => ['id' => (int) $row->id, 'delivery' => $row->canceled === $row->units ? 'canceled' : ($row->final === $row->units ? 'completed' : ($row->started > 0 ? 'in_progress' : 'pending')), 'payment' => $row->refund_due > 0 ? 'refund_due' : ($row->due === 0 ? 'paid' : ($row->retained === 0 ? 'unpaid' : 'partial')), 'due' => (int) $row->due, 'refund_due' => (int) $row->refund_due], $rows);
    }

    /** @return array{series: array, delivery: array, payment: array, balances: array, bucket: string} */
    public static function charts(array $filters): array
    {
        $from = CarbonImmutable::parse($filters['from'], LocalTime::zone());
        $to = CarbonImmutable::parse($filters['to'], LocalTime::zone());
        $days = (int) $from->diffInDays($to) + 1;
        $bucket = $days > 366 ? 'month' : ($days > 62 ? 'week' : 'day');
        $key = static fn (CarbonImmutable $date): string => ($bucket === 'month' ? $date->startOfMonth() : ($bucket === 'week' ? $date->startOfWeek(CarbonImmutable::MONDAY) : $date))->format('Y-m-d');
        $series = [];
        for ($date = $from; $date <= $to;) {
            $series[$key($date)] = ['date' => $key($date), 'from' => max($filters['from'], $key($date)), 'to' => min($filters['to'], ($bucket === 'month' ? $date->endOfMonth() : ($bucket === 'week' ? $date->endOfWeek(CarbonImmutable::SUNDAY) : $date))->format('Y-m-d')), 'gross' => 0, 'refunds' => 0, 'net' => 0];
            $date = $bucket === 'month' ? $date->startOfMonth()->addMonth() : ($bucket === 'week' ? $date->startOfWeek(CarbonImmutable::MONDAY)->addWeek() : $date->addDay());
        }
        foreach (['payments' => 'gross', 'refunds' => 'refunds'] as $table => $metric) {
            $postings = DB::table($table)->whereBetween('posted_at', [$filters['start'], $filters['end']])->selectRaw('posted_at,SUM(amount) amount')->groupBy('posted_at')->get();
            foreach ($postings as $posting) {
                $dateKey = $key(CarbonImmutable::parse($posting->posted_at, 'UTC')->setTimezone(LocalTime::zone()));
                $series[$dateKey][$metric] += (int) $posting->amount;
            }
        }
        foreach ($series as &$point) {
            $point['net'] = $point['gross'] - $point['refunds'];
        }
        unset($point);
        $states = self::orderStates($filters['end']);
        $delivery = array_fill_keys(['pending', 'in_progress', 'completed', 'canceled'], 0);
        $payment = array_fill_keys(['unpaid', 'partial', 'paid', 'refund_due'], 0);
        $balances = ['due' => 0, 'refund_due' => 0, 'completed_unpaid' => 0];
        foreach ($states as $state) {
            $delivery[$state['delivery']]++;
            $payment[$state['payment']]++;
            $balances['due'] += $state['due'];
            $balances['refund_due'] += $state['refund_due'];
            if ($state['delivery'] === 'completed' && $state['due'] > 0) {
                $balances['completed_unpaid']++;
            }
        }

        return compact('series', 'delivery', 'payment', 'balances', 'bucket');
    }

    /** @return array{filters: array, report: array, breakdowns: array, charts: array, employeeHours: Collection, recordRows: LengthAwarePaginator} */
    public static function viewData(): array
    {
        $filters = self::filters();
        $report = self::financial($filters['start'], $filters['end']);
        $breakdowns = self::breakdowns($filters['start'], $filters['end']);
        $charts = self::charts($filters);
        $employeeHours = DB::table('employees')->orderBy('name')->get()->map(fn ($employee) => ['employee' => $employee, 'hours' => Staffing::hours($employee->id, $filters['start'], $filters['end'], true)]);
        $receipts = DB::table('payments')->whereBetween('posted_at', [$filters['start'], $filters['end']])->select('id', 'reference', 'amount', 'posted_at')->selectRaw("'payment' as kind");
        $returns = DB::table('refunds')->whereBetween('posted_at', [$filters['start'], $filters['end']])->select('id', 'reference', 'amount', 'posted_at')->selectRaw("'refund' as kind");
        $recordRows = DB::query()->fromSub($receipts->unionAll($returns), 'records')->orderBy('posted_at')->orderBy('reference')->paginate(25, ['*'], 'collections_page')->withQueryString();

        $commerce = CommerceReporting::data($filters['start'], $filters['end']);
        $outstanding = array_values(array_filter($commerce['documents'], static fn (array $document): bool => $document['due'] > 0 || $document['refund_due'] > 0));
        foreach (['documents' => [$outstanding, 'balances_page', 25], 'stock' => [$commerce['stock'], 'stock_page', 50]] as $key => [$rows, $parameter, $perPage]) {
            $page = LengthAwarePaginator::resolveCurrentPage($parameter);
            $commerce[$key] = (new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page, ['path' => request()->url(), 'pageName' => $parameter]))->withQueryString();
        }
        $commerceRecords = CommerceReporting::settlements($filters['start'], $filters['end'])
            ->select('s.*', 'u.name as cashier', 'p.name as method', 'c.reference as session')
            ->orderBy('s.posted_at')->orderBy('s.id')->paginate(25, ['*'], 'commerce_page')->withQueryString();

        return compact('commerceRecords', 'commerce', 'filters', 'report', 'breakdowns', 'charts', 'employeeHours', 'recordRows');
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
