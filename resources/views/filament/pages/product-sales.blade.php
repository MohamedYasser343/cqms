<x-filament-panels::page>
<div class="cq-shell cq-page-commerce cq-page-sales">
@include('filament.pages.commerce-header')

@if($user->canDo('product_sales')&&!$selected)

@if($items->where('active',1)->filter(fn($item)=>in_array($item->kind,['retail','both']))->isEmpty())<p class="cq-empty">{{ __('No active retail products. Ask a manager to add products and receive stock.') }}</p>@else
<x-op action="product-sale" label="Create product sale" data-entry-workspace="sale">
<div class="cq-entry-layout"><div class="cq-entry-main"><x-entry-catalog/>
<section class="cq-selection"><div class="cq-picker-heading"><h2>{{ __('Selected products') }}</h2><span class="cq-count" data-entry-count>0</span></div><p class="cq-selection-empty" data-entry-empty hidden>{{ __('No products selected. Choose a product above to begin.') }}</p><x-stock-lines :items="$items"/></section></div>
<aside class="cq-checkout"><div class="cq-checkout-heading"><h2>{{ __('Payment and save') }}</h2></div>
<p class="cq-checkout-total"><span>{{ __('Total') }}</span><strong data-entry-total aria-live="polite">—</strong></p>
<x-select label="Collect now" name="collect_now" data-entry-choice><option value="1" data-choice-label="{{ __('Paid in full now') }}">{{ __('Collect full payment now') }}</option><option value="2" data-choice-label="{{ __('Part paid now') }}">{{ __('Collect part now — named customer required') }}</option><option value="0" data-choice-label="{{ __('Pay later') }}">{{ __('Collect later — named customer required') }}</option></x-select>
<details class="cq-advanced cq-customer-panel" data-customer-details><summary>{{ __('Customer details') }} <small>{{ __('Optional for full payment') }}</small></summary><x-select label="Customer" name="customer_id"><option value="">{{ __('Anonymous walk-in — full payment now') }}</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected((string)request('customer')===(string)$customer->id)>{{ $customer->name }} · {{ $customer->contact }}</option>@endforeach</x-select></details>
<x-field label="Checkout amount" name="checkout[amount]" :money="true"/>
<div class="cq-checkout-method" data-entry-payment><x-select label="Payment method" name="checkout[method_id]" data-entry-choice>@foreach($methods as $method)<option value="{{ $method->id }}" data-kind="{{ $method->kind }}" data-reference="{{ $method->reference_required }}">{{ __($method->name) }}</option>@endforeach</x-select>
<x-field label="External reference" name="checkout[external_reference]"/>
<details class="cq-advanced" data-cash-change><summary>{{ __('Calculate cash change') }}</summary><x-field label="Cash tender" name="checkout[tendered]" :money="true"/><p class="cq-change-result">{{ __('Change to return') }} <output data-entry-change>—</output></p></details></div>
<x-cash-opening :open-session="$openSession" :embedded="true"/>
<x-sale-discount/>
<div class="cq-save-zone" data-entry-submit><p data-save-hint data-empty-hint="{{ __('Choose a product to begin.') }}" data-ready-hint="{{ __('Ready to save the sale.') }}">{{ __('Choose a product to begin.') }}</p></div>
</aside></div></x-op>@endif
@endif
@if($selected)@include('filament.pages.commerce-document',['isPurchase'=>false])@endif
@if($selected)<x-cash-opening :open-session="$openSession"/>@endif
<details class="cq-card cq-jump-target" id="commerce-history" @if(!$user->canDo('product_sales')||request('q')||request('status')||request('documents_page')) open @endif><summary>{{ __('Recent product sales') }}</summary>@include('filament.pages.commerce-list',['isPurchase'=>false])</details>
</div>
</x-filament-panels::page>
