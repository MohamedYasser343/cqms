<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $payment?->reference??$document->reference }} · {{ __('Queen Library') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('cqms-print.css') }}?v={{ filemtime(public_path('cqms-print.css')) }}">
</head>
<body class="{{ $layout['paper']==='receipt'?'receipt':'' }}" style="--receipt-width:{{ $layout['width'] }}mm" data-receipt-width="{{ $layout['width'] }}" data-print-margin="{{ $layout['margin'] }}" data-paper="{{ $layout['paper'] }}">
<x-print-controls :layout="$layout" :back-url="($purchase?\App\Filament\Pages\Purchasing::getUrl(['purchase'=>$document->id]):\App\Filament\Pages\ProductSales::getUrl(['sale'=>$document->id]))"/>
@php
    $money=fn($amount)=>__($settings['currency']).' '.\App\Domain\Money::decimal((int)$amount,(int)$settings['precision']);
    $documentTitle=$payment
        ? __($purchase?($payment->original_id?'Supplier refund received':'Supplier payment'):($payment->original_id?'Product refund paid':'Product collection'))
        : __($purchase?'Purchasing':'Product sales');
@endphp
<main class="print-document">
    <x-print-header :organization="$settings['organization']??__('Queen Library')" :title="$documentTitle" :reference="$payment?->reference??$document->reference" :date="\App\Domain\LocalTime::display($payment?->posted_at??$document->posted_at)"/>
    <dl class="print-meta">
        @if($purchase||($document->customer_id&&filled($document->customer_name)))<div><dt>{{ __($purchase?'Supplier':'Customer') }}</dt><dd>{{ $purchase?$document->supplier_name:$document->customer_name }}</dd></div>@endif
        <div><dt>{{ __('Cashier') }}</dt><dd>{{ $actorName }}</dd></div>
        <div><dt>{{ __('Reference') }}</dt><dd><bdi>{{ $document->reference }}</bdi></dd></div>
        @if($payment)
            <div><dt>{{ __('Payment method') }}</dt><dd>{{ __($methodName) }}</dd></div>
            @if($payment->external_reference)<div><dt>{{ __('External reference') }}</dt><dd><bdi>{{ $payment->external_reference }}</bdi></dd></div>@endif
        @endif
        @if($originalReference)<div><dt>{{ __('Original payment') }}</dt><dd><bdi>{{ $originalReference }}</bdi></dd></div>@endif
    </dl>
    @unless($payment)<p class="print-note">{{ __('Goods document — payment is recorded separately') }}</p>@endunless
    @if($payment?->reason)<p class="print-note"><strong>{{ __('Return reason') }}:</strong> {{ $payment->reason }}</p>@endif
    <table class="print-items">
        <thead><tr><th>{{ __('Stock item') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Unit price') }}</th><th>{{ __('Amount') }}</th></tr></thead>
        <tbody>@foreach($lines as $line)<tr>
            <td>{{ $line->name }}@if(($line->discount_amount??0)>0)<small>{{ __('Line discount') }}: {{ $money($line->discount_amount) }}</small>@endif</td>
            <td data-label="{{ __('Quantity') }}">{{ \App\Domain\Money::decimal($line->quantity,3) }} {{ $line->unit }}</td>
            <td data-label="{{ __('Unit price') }}"><bdi>{{ $money($line->unit_price) }}</bdi></td>
            <td data-label="{{ __('Amount') }}"><bdi>{{ $money($line->amount) }}</bdi></td>
        </tr>@endforeach</tbody>
    </table>
    <table class="print-totals totals">
        @if(!$purchase&&($document->discount_amount??0)>0)
        <tr><td>{{ __('Original total') }}</td><td><bdi>{{ $money($lines->sum('amount')+$document->discount_amount) }}</bdi></td></tr>
        <tr><td>{{ __('Discount') }}</td><td><bdi>{{ $money($document->discount_amount) }}</bdi></td></tr>
        <tr><td>{{ __('Net total') }}</td><td><bdi>{{ $money($lines->sum('amount')) }}</bdi></td></tr>
        @endif
        @if($payment)
            <tr class="print-total-primary"><td>{{ __('This receipt') }}</td><td><bdi>{{ $money($payment->amount) }}</bdi></td></tr>
            @if($payment->tendered!==null)<tr><td>{{ __('Tendered') }}</td><td><bdi>{{ $money($payment->tendered) }}</bdi></td></tr><tr><td>{{ __('Change') }}</td><td><bdi>{{ $money($payment->change) }}</bdi></td></tr>@endif
        @endif
        @foreach(['charge'=>$purchase?'Received goods value':'Product charge','net_paid'=>$purchase?'Net paid to supplier':'Net customer collections','due'=>'Balance due','refund_due'=>$purchase?'Supplier owes back':'Refunds due'] as $metric=>$label)
            <tr @class(['print-total-primary'=>!$payment&&$loop->first])><td>{{ __($label) }}</td><td><bdi>{{ $money($balance[$metric]) }}</bdi></td></tr>
        @endforeach
    </table>
    <footer class="print-footer">{{ $payment?__('Balances shown are the snapshot when this payment was recorded. Reprints keep the same reference.'):__('This document shows goods separately from payments. Printing does not collect or pay money.') }}</footer>
</main>
</body>
</html>
