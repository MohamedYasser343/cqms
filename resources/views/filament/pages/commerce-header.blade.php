@php
$money=fn($amount)=>__($settings['currency']??'').' '.\App\Domain\Money::decimal((int)$amount,(int)($settings['precision']??2));
$quantity=fn($amount)=>rtrim(rtrim(\App\Domain\Money::decimal(abs((int)$amount),3),'0'),'.');
@endphp
@if(session('success'))<div class="cq-notice" role="status">{{ session('success') }}</div>@endif
@if(session('next_step'))<div class="cq-notice-next"><strong>{{ __('Your next step') }}</strong><p>{{ session('next_step') }}</p></div>@endif
@if($errors->any())<div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="cq-actions"><a class="cq-link" href="{{ \App\Filament\Pages\Overview::getUrl() }}">{{ __('Back to today') }}</a>@if($selected)<a class="cq-button" href="{{ $section==='purchasing'?\App\Filament\Pages\Purchasing::getUrl():\App\Filament\Pages\ProductSales::getUrl() }}">{{ $section==='purchasing'?__('Record a purchase'):__('Sell products') }}</a>@endif</div>

@if(session('commerce_receipt'))<a class="cq-button cq-receipt-link" href="{{ route('commerce.print',['kind'=>'settlement','id'=>session('commerce_receipt')]) }}">{{ __('Print saved payment receipt') }}</a>@endif
