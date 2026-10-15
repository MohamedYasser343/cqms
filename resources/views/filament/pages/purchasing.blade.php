<x-filament-panels::page>
<div class="cq-shell">
@include('filament.pages.commerce-header')
<div class="cq-hero"><div><h2>{{ __('Order goods, receive them, then record what was paid.') }}</h2><p>{{ __('Creating a purchase does not change stock or cash. Receiving goods increases stock and the supplier balance; paying the supplier is a separate action.') }}</p></div></div>
@if($user->canDo('purchasing'))
<details class="cq-card" @if($suppliers->isEmpty()||old('_operation')==='supplier') open @endif><summary>{{ __('Add a supplier') }}</summary><x-op action="supplier" label="Add supplier" :compact="true" data-inline-supplier><x-field label="Supplier name" name="name" required/><x-field label="Supplier contact" name="contact" required/></x-op></details>
<details class="cq-card" @if(!$selected||old('_operation')==='purchase') open @endif><summary>{{ __('New purchase') }}</summary>@if($items->where('active',1)->isEmpty())<p>{{ __('Add a stock item and a supplier first.') }}</p>@else<button type="button" class="cq-button secondary" data-show-supplier>{{ __('Add supplier here') }}</button><x-op action="purchase" label="Create purchase" :compact="true"><x-select label="Supplier" name="supplier_id" required><option value="">{{ __('Choose a supplier') }}</option>@foreach($suppliers->where('active',1) as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }} · {{ $supplier->contact }}</option>@endforeach</x-select><x-stock-lines :items="$items" :purchase="true"/></x-op>@endif</details>
@endif
@if($selected)@include('filament.pages.commerce-document',['isPurchase'=>true])@endif
@include('filament.pages.commerce-list',['isPurchase'=>true])
@if($user->canDo('purchasing'))<details class="cq-card"><summary>{{ __('Supplier details') }}</summary>@foreach($suppliers as $supplier)<details class="cq-card"><summary>{{ __('Update supplier') }} · {{ $supplier->name }}</summary><x-op action="supplier" :id="$supplier->id" label="Save supplier" :compact="true"><x-field label="Supplier name" name="name" :value="$supplier->name" required/><x-field label="Supplier contact" name="contact" :value="$supplier->contact" required/><x-select label="Active" name="active"><option value="1" @selected($supplier->active)>{{ __('Active') }}</option><option value="0" @selected(!$supplier->active)>{{ __('Inactive') }}</option></x-select></x-op></details>@endforeach</details> @endif
</div>
</x-filament-panels::page>
