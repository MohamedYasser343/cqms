<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class SalesLog
{
    public static function entries(User $user, ?int $customerId = null): LengthAwarePaginator
    {
        $filters = validator(request()->only('sales_search', 'sales_kind'), ['sales_search' => 'nullable|string|max:160', 'sales_kind' => 'nullable|in:service,product'])->validate();
        $search = trim($filters['sales_search'] ?? '');
        $kind = $filters['sales_kind'] ?? '';
        $services = DB::table('orders as o')->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->whereIn('o.lifecycle', ['issued', 'closed'])
            ->when(! ($user->canDo('orders') || $user->canDo('read')) || $kind === 'product', fn (Builder $query): Builder => $query->whereRaw('0=1'))
            ->selectRaw("'service' as kind, o.id, o.reference, c.name as customer_name, o.issued_at as occurred_at, o.lifecycle");
        $products = DB::table('product_sales as o')->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->when(! ($user->canDo('product_sales') || $user->canDo('read')) || $kind === 'service', fn (Builder $query): Builder => $query->whereRaw('0=1'))
            ->selectRaw("'product' as kind, o.id, o.reference, CASE WHEN o.customer_id IS NULL THEN NULL ELSE o.customer_name END as customer_name, o.posted_at as occurred_at, 'issued' as lifecycle");
        if ($customerId !== null) {
            $services->where('o.customer_id', $customerId);
            $products->where('o.customer_id', $customerId);
        }
        foreach ([[$services, 'order_lines', 'order_id'], [$products, 'product_sale_lines', 'sale_id']] as [$query, $lines, $foreign]) {
            if ($search !== '') {
                $query->where(function (Builder $query) use ($search, $lines, $foreign): void {
                    $query->where('o.reference', 'like', '%'.$search.'%')->orWhere('c.name', 'like', '%'.$search.'%')->orWhere('c.contact', 'like', '%'.$search.'%')
                        ->orWhereExists(fn (Builder $query): Builder => $query->selectRaw('1')->from($lines.' as l')->whereColumn('l.'.$foreign, 'o.id')->where('l.name', 'like', '%'.$search.'%'));
                    if ($lines === 'product_sale_lines') {
                        $query->orWhere('o.customer_name', 'like', '%'.$search.'%');
                    }
                });
            }
        }
        $entries = DB::query()->fromSub($services->unionAll($products), 'sales')->orderByDesc('occurred_at')->orderBy('kind')->orderByDesc('id')->paginate(15, ['*'], 'sales_page')->withQueryString();
        $serviceIds = $entries->where('kind', 'service')->pluck('id')->all();
        $productIds = $entries->where('kind', 'product')->pluck('id')->all();
        $serviceTotals = Ledger::orders($serviceIds);
        $productTotals = CommerceWorkspace::saleBalances($productIds);
        $serviceLines = DB::table('order_lines')->whereIn('order_id', $serviceIds)->orderBy('sequence')->get()->groupBy('order_id');
        $productLines = DB::table('product_sale_lines')->whereIn('sale_id', $productIds)->orderBy('id')->get()->groupBy('sale_id');
        foreach ($entries as $entry) {
            $service = $entry->kind === 'service';
            $entry->items = ($service ? $serviceLines : $productLines)->get($entry->id, collect())->pluck('name')->implode('، ');
            if ($service) {
                $totals = $serviceTotals[$entry->id];
                $entry->total = (int) $serviceLines->get($entry->id, collect())->sum('quoted');
                $entry->adjusted_total = $totals['charge'];
                $entry->due = $totals['due'];
                $entry->refund_due = $totals['refund_due'];
            } else {
                $totals = $productTotals->get($entry->id);
                $entry->total = (int) $productLines->get($entry->id, collect())->sum('amount');
                $entry->adjusted_total = (int) $totals->charge;
                $entry->due = max(0, (int) $totals->charge - (int) $totals->net_paid);
                $entry->refund_due = max(0, (int) $totals->net_paid - (int) $totals->charge);
            }
        }

        return $entries;
    }
}
