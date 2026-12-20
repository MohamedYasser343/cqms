<?php

namespace App\Http\Controllers;

use App\Domain\Ledger;
use App\Domain\PrintLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PrintController
{
    public function __invoke(Request $request, string $kind, int $id): mixed
    {
        $u = $request->user();
        abort_unless(in_array($kind, ['order', 'payment', 'refund', 'session']), 404);
        abort_unless($kind === 'session' ? ($u->canDo('cash') || $u->canDo('reports')) : ($u->canDo('orders') || $u->canDo('read')), 403);
        $settings = DB::table('settings')->pluck('value', 'key')->all();
        $order = null;
        $refundReason = null;
        $drawerName = null;
        $review = null;
        $rows = [];
        $totals = [];
        if ($kind === 'session') {
            $record = DB::table('cash_sessions')->where('id', $id)->first();
            abort_if($record === null, 404);
            abort_unless($u->canDo('approve') || $u->canDo('reports') || $record->cashier_id === $u->id, 403);
            $drawerName = DB::table('drawers')->where('id', $record->drawer_id)->value('name');
            $review = DB::table('cash_reviews')->where('session_id', $id)->first();
            $rows = DB::table('cash_movements')->where('session_id', $id)->get();
            $commerce = DB::table('commerce_settlements')->whereIn('movement_id', $rows->pluck('id'))->get()->keyBy('movement_id');
            foreach ($rows as $row) {
                if ($transaction = $commerce->get($row->id)) {
                    $row->name = __($transaction->document_type === 'sale' ? ($transaction->original_id ? 'Product refund paid' : 'Product collection') : ($transaction->original_id ? 'Supplier refund received' : 'Supplier payment'));
                    $row->reference = $transaction->reference;
                }
            }
            $totals = ['Opening float' => $record->opening_float, 'Expected' => $record->closed_at ? $record->expected : Ledger::expected($id), 'Counted' => $record->counted, 'Variance' => $record->variance];
        } else {
            $table = ['order' => 'orders', 'payment' => 'payments', 'refund' => 'refunds'][$kind];
            $record = DB::table($table)->where('id', $id)->first();
            abort_if($record === null, 404);
            $order = $kind === 'order' ? $record : DB::table('orders')->where('id', $kind === 'payment' ? $record->order_id : DB::table('refund_requests')->where('id', $record->request_id)->value('order_id'))->first();
            $ledger = Ledger::order($order->id);
            if ($kind !== 'order' && ! empty($record->receipt_snapshot)) {
                $ledger = array_replace($ledger, json_decode($record->receipt_snapshot, true));
            }$rows = $ledger['lines'];
            $totals = ['Service charge' => $ledger['charge'], 'Credits' => $ledger['credits'], 'Net retained' => $ledger['retained'], 'Current amount due' => $ledger['due'], 'Current refund due' => $ledger['refund_due']];
            if (($order->discount_amount ?? 0) > 0) {
                $totals = ['Original total' => $ledger['charge'] + $ledger['credits'] + $order->discount_amount, 'Discount' => $order->discount_amount, 'Credits' => $ledger['credits'], 'Net total' => $ledger['charge'], 'Net retained' => $ledger['retained'], 'Current amount due' => $ledger['due'], 'Current refund due' => $ledger['refund_due']];
            }
            if ($kind === 'payment') {
                $rows = DB::table('payment_allocations as a')->join('order_lines as l', 'l.id', '=', 'a.line_id')->where('a.payment_id', $id)->select('l.name', 'a.amount')->get();
                $totals = ['This receipt' => $record->amount, 'Tendered' => $record->tendered, 'Change' => $record->change] + $totals;
            }
            if ($kind === 'order') {
                foreach ($rows as $row) {
                    $row->employee_name = $row->employee_id ? DB::table('employees')->where('id', $row->employee_id)->value('name') : null;
                }
            }
            if ($kind === 'refund') {
                $refundReason = DB::table('refund_requests')->where('id', $record->request_id)->value('reason');
                $rows = DB::table('refund_allocations as r')->join('payment_allocations as a', 'a.id', '=', 'r.allocation_id')->join('payments as p', 'p.id', '=', 'a.payment_id')->join('order_lines as l', 'l.id', '=', 'a.line_id')->where('r.refund_id', $id)->select('l.name', 'r.amount', 'p.reference')->get();
                $totals = ['This refund' => $record->amount] + $totals;
            }
        }
        $customer = $order?->customer_id ? DB::table('customers')->find($order->customer_id) : null;
        $actorName = DB::table('users')->where('id', $record->actor_id ?? $record->cashier_id ?? $record->created_by ?? 0)->value('name');
        $methodName = isset($record->method_id) ? DB::table('payment_methods')->where('id', $record->method_id)->value('name') : null;

        $layout = PrintLayout::fromRequest($request, $settings);

        return view('print', compact('layout', 'kind', 'record', 'order', 'rows', 'totals', 'settings', 'customer', 'actorName', 'methodName', 'refundReason', 'drawerName', 'review'));
    }
}
