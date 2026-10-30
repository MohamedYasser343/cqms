<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $record->reference }} · {{ __('Queen Library') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('cqms-print.css') }}?v={{ filemtime(public_path('cqms-print.css')) }}">
</head>
<body class="{{ $layout['paper']==='receipt'?'receipt':'' }}" style="--receipt-width:{{ $layout['width'] }}mm" data-receipt-width="{{ $layout['width'] }}" data-print-margin="{{ $layout['margin'] }}" data-paper="{{ $layout['paper'] }}">
<x-print-controls :layout="$layout" :back-url="($kind==='session'?\App\Filament\Pages\CashSessions::getUrl():\App\Filament\Pages\Orders::getUrl(['order'=>$order->id]))"/>
@php
    $money=fn($n)=>__($settings['currency']??'').' '.number_format(($n??0)/(10**(int)($settings['precision']??2)),(int)($settings['precision']??2));
    $documentTitle=match($kind) {
        'order'=>__('Order summary'),
        'payment'=>__('Payment receipt'),
        'refund'=>__('Refund receipt'),
        'session'=>__('Cash session summary'),
    };
    $primaryTotal=match($kind) {
        'order'=>'Current amount due',
        'payment'=>'This receipt',
        'refund'=>'This refund',
        'session'=>'Expected',
    };
@endphp
<main class="print-document">
    <x-print-header :organization="$settings['organization']??__('Queen Library')" :title="$documentTitle" :reference="$record->reference" :date="\App\Domain\LocalTime::display($record->posted_at??$record->issued_at??$record->opened_at)"/>
    <dl class="print-meta">
        <div><dt>{{ __('Cashier') }}</dt><dd>{{ $actorName }}</dd></div>
        @if($methodName)<div><dt>{{ __('Payment method') }}</dt><dd>{{ __($methodName) }}</dd></div>@endif
        @if($order)
            @if($order->customer_id&&$customer)<div><dt>{{ __('Customer') }}</dt><dd>{{ $customer->name }}</dd></div>@endif
            <div><dt>{{ __('Order') }}</dt><dd><bdi>{{ $order->reference }}</bdi></dd></div>
        @endif
        @if($drawerName)
            <div><dt>{{ __('Cash drawer') }}</dt><dd>{{ $drawerName }} · {{ $record->forced?__('Forced closure'):__('Normal closure') }}</dd></div>
            <div><dt>{{ __('Review status') }}</dt><dd>{{ $review?__('Reviewed'):__('Not reviewed') }} @if($review) · {{ $review->reason }}@endif</dd></div>
        @endif
    </dl>
    <table class="print-items">
        <thead><tr><th>{{ __($kind==='session'?'Movement':'Service / allocation') }}</th><th>{{ __('Amount') }}</th>@if($kind==='order')<th>{{ __('Employee') }}</th><th>{{ __('Delivery') }}</th>@endif</tr></thead>
        <tbody>@foreach($rows as $row)<tr>
            <td>{{ $row->name??__($row->kind??'') }} @if(($row->discount_amount??0)>0)<small>{{ __('Line discount') }}: {{ $money($row->discount_amount) }}</small>@endif @if(isset($row->reference))<small>{{ __('Original') }}: <bdi>{{ $row->reference }}</bdi></small>@endif</td>
            <td data-label="{{ __('Amount') }}"><bdi>{{ $money($row->quoted??(($row->direction??1)*$row->amount)) }}</bdi></td>
            @if($kind==='order')<td data-label="{{ __('Employee') }}">{{ $row->employee_name??__('Unassigned') }}</td><td data-label="{{ __('Delivery') }}">{{ __($row->state) }}</td>@endif
        </tr>@endforeach</tbody>
    </table>
    @if($refundReason)<p class="print-note"><strong>{{ __('Refund reason') }}:</strong> {{ $refundReason }}</p>@endif
    <table class="print-totals totals">
        @foreach($totals as $label=>$amount)@if($amount!==null)<tr @class(['print-total-primary'=>$label===$primaryTotal])><td>{{ __($label) }}</td><td><bdi>{{ $money($amount) }}</bdi></td></tr>@endif @endforeach
    </table>
    @if($kind==='order'&&request('internal'))<p class="print-note"><strong>{{ __('Internal work notes') }}:</strong> {{ $order->notes }}</p>@endif
    @if($kind==='session')<footer class="print-footer"><p>{{ __('Reconciliation explanation') }}: {{ $record->reason }}</p><p>{{ __('Closed') }}: {{ \App\Domain\LocalTime::display($record->closed_at) }}</p></footer>@endif
</main>
</body>
</html>
