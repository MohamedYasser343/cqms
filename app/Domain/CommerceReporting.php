<?php

namespace App\Domain;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CommerceReporting
{
    /** @return array{metrics:array<string,int>,stock:array,documents:array,money:array} */
    public static function data(string $start, string $end): array
    {
        $saleLines = DB::table('product_sale_lines as l')->join('product_sales as s', 's.id', '=', 'l.sale_id')->whereBetween('s.posted_at', [$start, $end]);
        $returns = DB::table('product_returns')->whereBetween('posted_at', [$start, $end]);
        $receipts = DB::table('purchase_receipts')->whereBetween('posted_at', [$start, $end]);
        $purchaseReturns = DB::table('purchase_returns')->whereBetween('posted_at', [$start, $end]);
        $money = DB::table('commerce_settlements')->whereBetween('posted_at', [$start, $end]);
        $metrics = [
            'Product value net of returns' => (int) (clone $saleLines)->sum('l.amount') - (int) (clone $returns)->sum('amount'),
            'Product cost net of returns' => (int) (clone $saleLines)->sum('l.cost') - (int) (clone $returns)->sum('cost'),
            'Discarded product return cost' => (int) (clone $returns)->where('disposition', 'discard')->sum('cost'),
            'Product collections' => (int) (clone $money)->where('document_type', 'sale')->where('direction', 1)->sum('amount'),
            'Product money refunded' => (int) (clone $money)->where('document_type', 'sale')->where('direction', -1)->sum('amount'),
            'Received purchases net of returns' => (int) (clone $receipts)->sum('amount') - (int) (clone $purchaseReturns)->sum('amount'),
            'Actual supplier payments' => (int) (clone $money)->where('document_type', 'purchase')->where('direction', -1)->sum('amount'),
            'Actual supplier refunds' => (int) (clone $money)->where('document_type', 'purchase')->where('direction', 1)->sum('amount'),
            'Service material consumption cost' => -(int) DB::table('stock_movements')->whereBetween('posted_at', [$start, $end])->whereIn('kind', ['consumption', 'material_return'])->sum('value'),
            'Material waste cost' => -(int) DB::table('stock_movements')->whereBetween('posted_at', [$start, $end])->where('kind', 'waste')->sum('value'),
        ];
        $stock = DB::table('stock_items as i')->leftJoin('stock_movements as m', function ($join) use ($end) {
            $join->on('m.item_id', '=', 'i.id')->where('m.posted_at', '<=', $end);
        })->groupBy('i.id')->select('i.id', 'i.code', 'i.name', 'i.unit')->selectRaw('COALESCE(SUM(m.quantity),0) quantity,COALESCE(SUM(m.value),0) stock_value')->get()->all();
        $documents = self::documents($end)->get()->map(static fn (object $row): array => (array) $row)->all();
        $metrics['Product customer balances'] = array_sum(array_column(array_filter($documents, fn ($d) => $d['kind'] === 'sale'), 'due'));
        $metrics['Product refunds owed'] = array_sum(array_column(array_filter($documents, fn ($d) => $d['kind'] === 'sale'), 'refund_due'));
        $metrics['Supplier balances owed'] = array_sum(array_column(array_filter($documents, fn ($d) => $d['kind'] === 'purchase'), 'due'));
        $metrics['Supplier refunds owed'] = array_sum(array_column(array_filter($documents, fn ($d) => $d['kind'] === 'purchase'), 'refund_due'));

        $money = self::settlements($start, $end)
            ->groupBy('s.document_type', 's.actor_id', 's.method_id', 'm.session_id', 'u.name', 'p.name', 'c.reference')
            ->select('s.document_type as kind', 'u.name as cashier', 'p.name as method', 'c.reference as session')
            ->selectRaw('SUM(CASE WHEN s.original_id IS NULL THEN s.amount ELSE 0 END) gross, SUM(CASE WHEN s.original_id IS NOT NULL THEN s.amount ELSE 0 END) refunds, SUM(CASE WHEN s.original_id IS NULL THEN s.amount ELSE -s.amount END) net')
            ->orderBy('s.document_type')->orderBy('s.actor_id')->orderBy('s.method_id')->get()->all();

        return compact('metrics', 'stock', 'documents', 'money');
    }

    /** @return array<string, int> */
    public static function balances(string $end): array
    {
        $rows = self::documents($end)->select('kind')->selectRaw('SUM(due) due, SUM(refund_due) refund_due')->groupBy('kind')->get()->keyBy('kind');

        return [
            'Product customer balances' => (int) ($rows['sale']->due ?? 0),
            'Product refunds owed' => (int) ($rows['sale']->refund_due ?? 0),
            'Supplier balances owed' => (int) ($rows['purchase']->due ?? 0),
            'Supplier refunds owed' => (int) ($rows['purchase']->refund_due ?? 0),
        ];
    }

    private static function documents(string $end): Builder
    {
        $documents = null;
        foreach (['sale' => ['product_sales', 'product_sale_lines', 'sale_id', 'product_returns'], 'purchase' => ['purchases', 'purchase_receipts', 'purchase_id', 'purchase_returns']] as $kind => [$table, $lineTable, $foreign, $returnTable]) {
            $charges = DB::table($lineTable)->when($kind === 'purchase', fn (Builder $query): Builder => $query->where('posted_at', '<=', $end))->groupBy($foreign)->selectRaw("{$foreign} id,SUM(amount) amount");
            $credits = DB::table($returnTable)->where('posted_at', '<=', $end)->groupBy($foreign)->selectRaw("{$foreign} id,SUM(amount) amount");
            $paid = DB::table('commerce_settlements')->where('document_type', $kind)->where('posted_at', '<=', $end)->groupBy('document_id')->selectRaw('document_id id,SUM(direction*amount) amount');
            $direction = $kind === 'sale' ? 1 : -1;
            $balances = DB::table($table.' as d')->where('d.posted_at', '<=', $end)->leftJoinSub($charges, 'c', 'c.id', '=', 'd.id')->leftJoinSub($credits, 'r', 'r.id', '=', 'd.id')->leftJoinSub($paid, 'p', 'p.id', '=', 'd.id')->select('d.id', 'd.reference')->selectRaw('? kind, COALESCE(c.amount,0)-COALESCE(r.amount,0) charge,COALESCE(p.amount,0)*? net_paid', [$kind, $direction]);
            $rows = DB::query()->fromSub($balances, 'b')->select('b.*')->selectRaw('MAX(0,charge-net_paid) due, MAX(0,net_paid-charge) refund_due');
            $documents = $documents === null ? $rows : $documents->unionAll($rows);
        }

        return DB::query()->fromSub($documents, 'documents');
    }

    public static function settlements(string $start, string $end): Builder
    {
        return DB::table('commerce_settlements as s')
            ->join('users as u', 'u.id', '=', 's.actor_id')
            ->join('payment_methods as p', 'p.id', '=', 's.method_id')
            ->leftJoin('cash_movements as m', 'm.id', '=', 's.movement_id')
            ->leftJoin('cash_sessions as c', 'c.id', '=', 'm.session_id')
            ->whereBetween('s.posted_at', [$start, $end]);
    }
}
