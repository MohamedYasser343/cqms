<?php

namespace App\Domain;

use App\Filament\Pages\Orders;
use App\Filament\Pages\ProductSales;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CustomerWorkspace
{
    /** @return array<string, mixed> */
    public static function data(User $user): array
    {
        Access::require($user, 'customers');
        $filters = validator(request()->only('search', 'customer'), ['search' => 'nullable|string|max:160', 'customer' => 'nullable|integer|min:1'])->validate();
        $search = trim($filters['search'] ?? '');
        $customers = DB::table('customers')->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('contact', 'like', '%'.$search.'%')))->orderBy('name')->paginate(20, ['*'], 'customers_page')->withQueryString();
        $customer = isset($filters['customer']) ? DB::table('customers')->where('id', $filters['customer'])->first() : null;
        abort_if(isset($filters['customer']) && ! $customer, 404);
        $sales = null;
        $history = null;
        $summary = ['charge' => 0, 'net_paid' => 0, 'due' => 0, 'refund_due' => 0];
        if ($customer) {
            $sales = SalesLog::entries($user, $customer->id);
            $services = Ledger::orders(DB::table('orders')->where('customer_id', $customer->id)->whereIn('lifecycle', ['issued', 'closed'])->pluck('id')->all());
            $products = CommerceWorkspace::saleBalances(DB::table('product_sales')->where('customer_id', $customer->id)->pluck('id')->all());
            foreach ($services as $balance) {
                foreach ($summary as $key => $value) {
                    $summary[$key] += $balance[$key === 'net_paid' ? 'retained' : $key];
                }
            }
            foreach ($products as $balance) {
                $summary['charge'] += (int) $balance->charge;
                $summary['net_paid'] += (int) $balance->net_paid;
                $summary['due'] += max(0, (int) $balance->charge - (int) $balance->net_paid);
                $summary['refund_due'] += max(0, (int) $balance->net_paid - (int) $balance->charge);
            }
            $serviceIds = DB::table('orders')->where('customer_id', $customer->id)->select('id');
            $saleIds = DB::table('product_sales')->where('customer_id', $customer->id)->select('id');
            $lineIds = DB::table('order_lines')->whereIn('order_id', $serviceIds)->select('id');
            $events = DB::table('orders')->whereIn('id', $serviceIds)->selectRaw("id, created_at time, 'Service order' event, reference detail, NULL amount, 'service' kind, id document_id");
            $sources = [
                ['orders', 'id', $serviceIds, 'issued_at', 'Order issued', 'reference', 'NULL', 'service', 'id'],
                ['orders', 'id', $serviceIds, 'closed_at', 'Order closed', 'reference', 'NULL', 'service', 'id'],
                ['payments', 'order_id', $serviceIds, 'posted_at', 'Payment receipt', 'reference', 'amount', 'service', 'order_id'],
                ['refunds', 'request_id', DB::table('refund_requests')->whereIn('order_id', $serviceIds)->select('id'), 'posted_at', 'Refund receipt', 'reference', '-amount', 'refund', 'request_id'],
                ['credits', 'line_id', $lineIds, 'posted_at', 'Credit', 'reason', '-amount', 'line', 'line_id'],
                ['refund_requests', 'order_id', $serviceIds, 'created_at', 'Refund request', 'reason', 'amount', 'service', 'order_id'],
                ['order_lines', 'order_id', $serviceIds, 'started_at', 'Work started', 'name', 'NULL', 'service', 'order_id'],
                ['order_lines', 'order_id', $serviceIds, 'completed_at', 'Finished', 'name', 'NULL', 'service', 'order_id'],
                ['product_sales', 'id', $saleIds, 'posted_at', 'Product sales', 'reference', 'NULL', 'product', 'id'],
                ['product_returns', 'sale_id', $saleIds, 'posted_at', 'Returned', 'reason', '-amount', 'product', 'sale_id'],
            ];
            foreach ($sources as [$table, $foreign, $ids, $time, $label, $detail, $amount, $kind, $document]) {
                $events->unionAll(DB::table($table)->whereIn($foreign, $ids)->whereNotNull($time)->selectRaw("id, {$time} time, ? event, {$detail} detail, {$amount} amount, ? kind, {$document} document_id", [$label, $kind]));
            }
            $events->unionAll(DB::table('commerce_settlements')->where('document_type', 'sale')->whereIn('document_id', $saleIds)->selectRaw("id, posted_at time, CASE WHEN direction=1 THEN 'Product collection' ELSE 'Product refund paid' END event, reference detail, direction*amount amount, 'product' kind, document_id"));
            $history = DB::query()->fromSub($events, 'events')->orderByDesc('time')->orderBy('event')->orderByDesc('id')->paginate(25, ['*'], 'history_page')->withQueryString();
            foreach ($history as $event) {
                $document = (int) $event->document_id;
                if ($event->kind === 'line') {
                    $document = (int) DB::table('order_lines')->where('id', $document)->value('order_id');
                } elseif ($event->kind === 'refund') {
                    $document = (int) DB::table('refund_requests')->where('id', $document)->value('order_id');
                }
                $event->url = $event->kind === 'product' ? ProductSales::getUrl(['sale' => $document]) : Orders::getUrl(['order' => $document]);
            }
        }
        $settings = DB::table('settings')->pluck('value', 'key');
        $money = fn (int $amount): string => __($settings['currency'] ?? '').' '.($amount < 0 ? '−' : '').Money::decimal(abs($amount), (int) ($settings['precision'] ?? 2));

        return compact('user', 'customers', 'customer', 'sales', 'history', 'summary', 'money');
    }
}
