<?php

namespace App\Http\Controllers;

use App\Domain\PrintLayout;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CommercePrintController
{
    public function __invoke(Request $request, string $kind, int $id): mixed
    {
        abort_unless(in_array($kind, ['sale', 'purchase', 'settlement']), 404);
        $user = $request->user();
        $payment = $kind === 'settlement' ? DB::table('commerce_settlements')->where('id', $id)->first() : null;
        if ($kind === 'settlement') {
            abort_if($payment === null, 404);
        }
        $purchase = $kind === 'purchase' || $payment?->document_type === 'purchase';
        abort_unless($user->canDo($purchase ? 'purchasing' : 'product_sales') || $user->canDo('read'), 403);
        $document = DB::table($purchase ? 'purchases' : 'product_sales')->where('id', $payment->document_id ?? $id)->first();
        abort_if($document === null, 404);
        $lines = DB::table($purchase ? 'purchase_lines' : 'product_sale_lines')->where($purchase ? 'purchase_id' : 'sale_id', $document->id)->get();
        $balance = $payment ? json_decode($payment->snapshot, true) : ($purchase ? (new Purchasing($user))->balance($id) : (new ProductSales($user))->balance($id));
        $settings = DB::table('settings')->pluck('value', 'key')->all();
        $settings['currency'] = $document->currency;
        $settings['precision'] = $document->precision;
        $methodName = $payment ? DB::table('payment_methods')->where('id', $payment->method_id)->value('name') : null;

        $actorName = DB::table('users')->where('id', $payment->actor_id ?? $document->actor_id)->value('name');
        $originalReference = $payment?->original_id ? DB::table('commerce_settlements')->where('id', $payment->original_id)->value('reference') : null;

        $layout = PrintLayout::fromRequest($request, $settings);

        return view('commerce-print', compact('layout', 'actorName', 'originalReference', 'kind', 'purchase', 'payment', 'document', 'lines', 'balance', 'settings', 'methodName'));
    }
}
