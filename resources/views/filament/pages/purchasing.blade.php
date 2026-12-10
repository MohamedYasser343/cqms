<x-filament-panels::page>
<div class="cq-shell cq-page-commerce cq-page-purchasing">
@include('filament.pages.commerce-header')

@if($user->canDo('purchasing')&&!$selected)

@if($items->where('active',1)->isEmpty())<div class="cq-card"><p>{{ __('Add a stock item first.') }}</p><a class="cq-button" href="{{ \App\Filament\Pages\Inventory::getUrl() }}#new-item">{{ __('Add item') }}</a></div>@else
<x-op action="quick-purchase" label="Save purchase" data-entry-workspace="purchase">
<div class="cq-entry-layout"><div class="cq-entry-main">
<section class="cq-supplier-choice"><div class="cq-picker-heading"><h2>{{ __('Who are you buying from?') }}</h2><button type="button" class="cq-link" data-show-supplier>{{ __('Add supplier here') }}</button></div><x-select label="Supplier" name="supplier_id" required><option value="">{{ __('Choose a supplier') }}</option>@foreach($suppliers->where('active',1) as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</x-select></section>
<x-entry-catalog/>
<section class="cq-selection"><div class="cq-picker-heading"><h2>{{ __('Selected products') }}</h2><span class="cq-count" data-entry-count>0</span></div><p class="cq-selection-empty" data-entry-empty hidden>{{ __('No products selected. Choose a product above to begin.') }}</p><x-stock-lines :items="$items" :purchase="true" operation="quick-purchase"/></section></div>
<aside class="cq-checkout"><div class="cq-checkout-heading"><h2>{{ __('Receive and pay') }}</h2></div><p class="cq-checkout-total"><span>{{ __('Purchase total') }}</span><strong data-entry-total aria-live="polite">—</strong></p>
<x-select label="Goods" name="received_now" data-entry-choice><option value="1">{{ __('Received now') }}</option><option value="0">{{ __('Ordered for later') }}</option></x-select>
<x-select label="Supplier payment" name="pay_now" data-entry-choice><option value="1">{{ __('Paid in full now') }}</option><option value="0">{{ __('Pay later') }}</option></x-select>
<div class="cq-checkout-method" data-entry-payment><x-select label="Payment method" name="checkout[method_id]" data-entry-choice>@foreach($methods as $method)<option value="{{ $method->id }}" data-kind="{{ $method->kind }}" data-reference="{{ $method->reference_required }}">{{ __($method->name) }}</option>@endforeach</x-select><x-field label="External reference" name="checkout[external_reference]"/></div>
<p class="cq-notice-next">{{ __('Supplier payments are recorded separately and do not change the cash drawer.') }}</p>
<div class="cq-save-zone" data-entry-submit><p data-save-hint data-empty-hint="{{ __('Choose a product to begin.') }}" data-ready-hint="{{ __('Ready to save the purchase.') }}">{{ __('Choose a product to begin.') }}</p></div>
</aside></div></x-op>@endif
@endif
<details class="cq-card" @if($suppliers->isEmpty()||old('_operation')==='supplier') open @endif><summary>{{ __('Add a supplier') }}</summary><x-op action="supplier" label="Add supplier" data-inline-supplier><x-field label="Supplier name" name="name" required/><x-field label="Supplier contact" name="contact" required/></x-op></details>

@if($selected)@include('filament.pages.commerce-document',['isPurchase'=>true])@endif
<details class="cq-card cq-jump-target" id="commerce-history" @if(!$user->canDo('purchasing')||request('q')||request('status')||request('documents_page')) open @endif><summary>{{ __('Recent purchases') }}</summary>@include('filament.pages.commerce-list',['isPurchase'=>true])</details>
@if($user->canDo('purchasing'))<details class="cq-card"><summary>{{ __('Supplier details') }}</summary>@foreach($suppliers as $supplier)<details class="cq-detail"><summary>{{ $supplier->name }}</summary><x-op action="supplier" :id="$supplier->id" label="Save supplier"><x-field label="Supplier name" name="name" :value="$supplier->name" required/><x-field label="Supplier contact" name="contact" :value="$supplier->contact" required/><x-select label="Active" name="active"><option value="1" @selected($supplier->active)>{{ __('Active') }}</option><option value="0" @selected(!$supplier->active)>{{ __('Inactive') }}</option></x-select></x-op></details>@endforeach</details>@endif
</div>
</x-filament-panels::page>
