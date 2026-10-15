<x-filament-panels::page>
<div class="cq-shell">
@include('filament.pages.commerce-header')
<div class="cq-hero"><div><h2>{{ __('Sell available products and keep every collection clear.') }}</h2><p>{{ __('Confirming the sale removes the products from stock. Choose a named customer when any money will be collected later.') }}</p></div></div>
@if($user->canDo('product_sales'))
<details class="cq-card" @if(!$selected||old('_operation')==='product-sale') open @endif><summary>{{ __('New product sale') }}</summary>@if($items->where('active',1)->filter(fn($item)=>in_array($item->kind,['retail','both']))->isEmpty())<p>{{ __('No active retail products. Ask a manager to add products and receive stock.') }}</p>@else
<x-op action="product-sale" label="Create product sale"><x-stock-lines :items="$items"/>
<x-select label="Customer" name="customer_id"><option value="">{{ __('Anonymous walk-in — full payment now') }}</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} · {{ $customer->contact }}</option>@endforeach</x-select>
<x-select label="Collect now" name="collect_now"><option value="1">{{ __('Collect full payment now') }}</option><option value="2">{{ __('Collect part now — named customer required') }}</option><option value="0">{{ __('Collect later — named customer required') }}</option></x-select>
<x-field label="Checkout amount" name="checkout[amount]" :money="true" readonly help="The total is calculated from the products. Choose partial payment to enter a smaller amount."/>
<x-select label="Payment method" name="checkout[method_id]">@foreach($methods as $method)<option value="{{ $method->id }}" data-kind="{{ $method->kind }}" data-reference="{{ $method->reference_required }}">{{ __($method->name) }}</option>@endforeach</x-select>
<x-field label="Cash tender" name="checkout[tendered]" :money="true"/><x-field label="External reference" name="checkout[external_reference]"/>
@unless($openSession)<p class="cq-notice-next" data-cash-warning>{{ __('Cash needs your open cash session.') }} <a class="cq-link" target="_blank" rel="noopener" href="{{ \App\Filament\Pages\CashSessions::getUrl() }}">{{ __('Open cash session') }}</a></p>@endunless
</x-op>@endif</details>
@endif
@if($selected)@include('filament.pages.commerce-document',['isPurchase'=>false])@endif
@include('filament.pages.commerce-list',['isPurchase'=>false])
</div>
</x-filament-panels::page>
