<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CommerceWorkspace
{
    public static function data(User $user, string $section): array
    {
        validator(request()->only(['q', 'item', 'status', 'service_search']), ['q' => 'nullable|string|max:160', 'item' => 'nullable|integer|min:1', 'status' => 'nullable|in:due,refund_due,waiting', 'service_search' => 'nullable|string|max:160'])->validate();
        $query = trim((string) request('q', ''));
        $itemQuery = DB::table('stock_items')->when($section === 'inventory' && $query !== '', fn (Builder $q): Builder => $q->where(fn (Builder $q): Builder => $q->where('name', 'like', '%'.$query.'%')->orWhere('code', 'like', '%'.$query.'%')))->orderBy('name');
        $items = $section === 'inventory' ? $itemQuery->paginate(20, ['*'], 'items_page')->withQueryString() : $itemQuery->get();
        $selectedItemId = $section === 'inventory' ? (request('item') ?: old('_record')) : null;
        $itemDetails = collect();
        if ($selectedItemId) {
            $itemDetails = DB::table('stock_items')->where('id', (int) $selectedItemId)->get();
        }
        $movementItems = $section === 'inventory' ? DB::table('stock_items')->select('id', 'name')->orderBy('name')->get() : collect();
        $limited = ! $user->canDo('inventory') && ! $user->canDo('read') && ! $user->canDo('product_sales');
        $serviceQuery = DB::table('order_lines as l')->join('orders as o', 'o.id', '=', 'l.order_id')->where('o.lifecycle', 'issued')->whereIn('l.state', ['in_progress', 'completed'])->when($limited, fn (Builder $q): Builder => $q->where('l.employee_id', DB::table('employees')->where('user_id', $user->id)->where('active', 1)->value('id') ?? 0))->when($section !== 'inventory', fn (Builder $query): Builder => $query->whereRaw('0=1'))->when(request()->filled('service_search'), fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->where('o.reference', 'like', '%'.request('service_search').'%')->orWhere('l.name', 'like', '%'.request('service_search').'%')))->select('l.*', 'o.reference')->orderByDesc('l.id');
        $serviceLines = (clone $serviceQuery)->paginate(25, ['l.*', 'o.reference'], 'service_page')->withQueryString();
        $movements = DB::table('stock_movements as m')->join('stock_items as i', 'i.id', '=', 'm.item_id')->when($limited, fn (Builder $q): Builder => $q->whereIn('m.service_line_id', (clone $serviceQuery)->reorder()->select('l.id')))->when(request()->filled('item'), fn (Builder $q): Builder => $q->where('m.item_id', (int) request('item')))->select('m.*', 'i.name', 'i.unit')->orderByDesc('m.id')->paginate(50, ['*'], 'movements_page')->withQueryString();
        $selected = null;
        $lines = collect();
        $events = collect();
        $settlements = collect();
        $receiptEvents = collect();
        $balance = [];
        $documents = collect();
        $suppliers = collect();
        $customers = collect();
        if ($section === 'purchasing' || $section === 'product-sales') {
            $purchase = $section === 'purchasing';
            $table = $purchase ? 'purchases' : 'product_sales';
            $parameter = $purchase ? 'purchase' : 'sale';
            $documents = self::documents($purchase)->when($query !== '', fn (Builder $q): Builder => $q->where(fn (Builder $q): Builder => $q->where('d.reference', 'like', '%'.$query.'%')->orWhere($purchase ? 'd.supplier_name' : 'd.customer_name', 'like', '%'.$query.'%')))->when(request('status') === 'due', fn (Builder $q): Builder => $q->whereRaw('charge > net_paid'))->when(request('status') === 'refund_due', fn (Builder $q): Builder => $q->whereRaw('net_paid > charge'))->when(request('status') === 'waiting', fn (Builder $q): Builder => $q->where('remaining_quantity', '>', 0))->orderByDesc('d.id')->paginate(25, ['*'], 'documents_page')->withQueryString();
            if (request()->filled($parameter)) {
                $id = filter_var(request($parameter), FILTER_VALIDATE_INT);
                abort_unless($id && $id > 0, 404);
                $selected = DB::table($table)->where('id', $id)->first();
                abort_if($selected === null, 404);
                $lines = DB::table($purchase ? 'purchase_lines' : 'product_sale_lines')->where($purchase ? 'purchase_id' : 'sale_id', $id)->get();
                $receiptEvents = $purchase ? DB::table('purchase_receipts')->where('purchase_id', $id)->get() : collect();
                $events = DB::table($purchase ? 'purchase_returns' : 'product_returns')->where($purchase ? 'purchase_id' : 'sale_id', $id)->get();
                foreach ($lines as $line) {
                    $line->returned = (int) $events->where('line_id', $line->id)->sum('quantity');
                    $line->received = $purchase ? (int) $receiptEvents->where('line_id', $line->id)->sum('quantity') : $line->quantity;
                }
                $settlements = DB::table('commerce_settlements as s')->join('payment_methods as m', 'm.id', '=', 's.method_id')->where('document_type', $purchase ? 'purchase' : 'sale')->where('document_id', $id)->select('s.*', 'm.name as method_name', 'm.kind as method_kind', 'm.reference_required')->get();
                foreach ($settlements as $settlement) {
                    $settlement->refundable = $settlement->original_id === null ? max(0, $settlement->amount - (int) $settlements->where('original_id', $settlement->id)->sum('amount')) : 0;
                }
                $balance = $purchase ? (new Purchasing($user))->balance($id) : (new ProductSales($user))->balance($id);
            }
            if ($purchase) {
                $suppliers = DB::table('suppliers')->orderBy('name')->get();
            } else {
                $customers = DB::table('customers')->orderBy('name')->get();
            }
        }
        $methods = DB::table('payment_methods')->where('active', 1)->get();
        $settings = DB::table('settings')->pluck('value', 'key')->all();
        $consumptions = $section === 'inventory' && ($user->canDo('inventory') || $user->canDo('work') || $user->canDo('read')) ? self::returnableMaterials($user)->when($query !== '', fn (Builder $q): Builder => $q->where(fn (Builder $search): Builder => $search->where('i.name', 'like', '%'.$query.'%')->orWhere('i.code', 'like', '%'.$query.'%')))->paginate(20, ['*'], 'returns_page')->withQueryString() : collect();
        $openSession = DB::table('cash_sessions')->where('cashier_id', $user->id)->whereNull('closed_at')->first();
        $money = fn (int $amount): string => __($settings['currency'] ?? '').' '.Money::decimal($amount, (int) ($settings['precision'] ?? 2));
        $quantity = fn (int $amount): string => rtrim(rtrim(Money::decimal(abs($amount), 3), '0'), '.');

        return compact('itemDetails', 'movementItems', 'money', 'quantity', 'user', 'section', 'items', 'serviceLines', 'movements', 'consumptions', 'documents', 'selected', 'lines', 'receiptEvents', 'events', 'settlements', 'balance', 'suppliers', 'customers', 'methods', 'settings', 'openSession');
    }

    public static function returnableMaterials(User $user): Builder
    {
        $returns = DB::table('stock_movements')->whereNotNull('origin_id')->groupBy('origin_id')->selectRaw('origin_id, SUM(quantity) quantity');

        return DB::table('stock_movements as m')->join('stock_items as i', 'i.id', '=', 'm.item_id')->join('order_lines as l', 'l.id', '=', 'm.service_line_id')->join('orders as o', 'o.id', '=', 'l.order_id')->leftJoinSub($returns, 'r', 'r.origin_id', '=', 'm.id')->where('m.kind', 'consumption')->where('o.lifecycle', 'issued')->whereIn('l.state', ['in_progress', 'completed'])->when(! $user->canDo('inventory') && $user->canDo('work'), fn (Builder $q): Builder => $q->where('l.employee_id', DB::table('employees')->where('user_id', $user->id)->where('active', 1)->value('id') ?? 0))->whereRaw('-m.quantity > COALESCE(r.quantity,0)')->select('m.*', 'i.name', 'i.unit', 'o.reference', 'l.name as service_name')->selectRaw('-m.quantity-COALESCE(r.quantity,0) remaining')->orderByDesc('m.id');
    }

    /** @return Collection<array-key, \stdClass> */
    public static function saleBalances(array $ids): Collection
    {
        return self::documents(false)->whereIn('d.id', $ids)->get()->keyBy('id');
    }

    private static function documents(bool $purchase): Builder
    {
        $foreign = $purchase ? 'purchase_id' : 'sale_id';
        $charges = DB::table($purchase ? 'purchase_receipts' : 'product_sale_lines')->groupBy($foreign)->selectRaw($foreign.' document_id, SUM(amount) amount, SUM(quantity) quantity');
        $returns = DB::table($purchase ? 'purchase_returns' : 'product_returns')->groupBy($foreign)->selectRaw($foreign.' document_id, SUM(amount) amount');
        $paid = DB::table('commerce_settlements')->where('document_type', $purchase ? 'purchase' : 'sale')->groupBy('document_id')->selectRaw('document_id, SUM(direction*amount) amount');
        $ordered = DB::table($purchase ? 'purchase_lines' : 'product_sale_lines')->groupBy($foreign)->selectRaw($foreign.' document_id, SUM(quantity) quantity');
        $balances = DB::table($purchase ? 'purchases as d' : 'product_sales as d')->leftJoinSub($charges, 'c', 'c.document_id', '=', 'd.id')->leftJoinSub($returns, 'r', 'r.document_id', '=', 'd.id')->leftJoinSub($paid, 'p', 'p.document_id', '=', 'd.id')->leftJoinSub($ordered, 'o', 'o.document_id', '=', 'd.id')->select('d.*')->selectRaw('COALESCE(c.amount,0)-COALESCE(r.amount,0) charge, COALESCE(p.amount,0)*'.($purchase ? '-1' : '1').' net_paid, COALESCE(o.quantity,0)-COALESCE(c.quantity,0) remaining_quantity, COALESCE(c.quantity,0) received_quantity');

        return DB::query()->fromSub($balances, 'd')->select('d.*');
    }
}
