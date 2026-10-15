@php
$money=fn($amount)=>__($settings['currency']??'').' '.\App\Domain\Money::decimal((int)$amount,(int)($settings['precision']??2));
$quantity=fn($amount)=>rtrim(rtrim(\App\Domain\Money::decimal(abs((int)$amount),3),'0'),'.');
@endphp
@if(session('success'))<div class="cq-notice" role="status">{{ session('success') }}</div>@endif
@if(session('next_step'))<div class="cq-notice-next"><strong>{{ __('Your next step') }}</strong><p>{{ session('next_step') }}</p></div>@endif
@if($errors->any())<div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="cq-actions"><a class="cq-link" href="{{ \App\Filament\Pages\Inventory::getUrl() }}">{{ __('Inventory') }}</a>@if($user->canDo('purchasing')||$user->canDo('read'))<a class="cq-link" href="{{ \App\Filament\Pages\Purchasing::getUrl() }}">{{ __('Purchasing') }}</a>@endif @if($user->canDo('product_sales')||$user->canDo('read'))<a class="cq-link" href="{{ \App\Filament\Pages\ProductSales::getUrl() }}">{{ __('Product sales') }}</a>@endif</div>

@if(session('commerce_receipt'))<a class="cq-button cq-receipt-link" href="{{ route('commerce.print',['kind'=>'settlement','id'=>session('commerce_receipt')]) }}">{{ __('Print saved payment receipt') }}</a>@endif
