<div class="cq-entry-header">
    <a class="cq-link" href="{{ \App\Filament\Pages\Overview::getUrl() }}">{{ __('Back to today') }}</a>
    <a class="cq-button secondary cq-history-link" href="#order-history">
        @svg('heroicon-o-magnifying-glass', 'fi-icon', ['aria-hidden' => 'true'])
        {{ __('Order history') }}
    </a>
</div>
<x-op action="service-order" label="Save order" data-entry-workspace="service">
<div class="cq-entry-layout">
<div class="cq-entry-main">
<x-entry-catalog :service="true"/>
<button type="button" class="cq-button secondary cq-other-service" data-add-custom-service>{{ __('Other service') }}</button>
<section class="cq-selection"><div class="cq-picker-heading"><h2>{{ __('Selected services') }}</h2><span class="cq-count" data-entry-count>0</span></div>
<p class="cq-selection-empty" data-entry-empty hidden>{{ __('No services selected. Choose a service above to begin.') }}</p>
<div id="order-lines" data-service-lines data-precision="{{ (int)($settings['precision']??2) }}" data-currency="{{ __($settings['currency']??'') }}">
<div class="cq-line-form" data-line>
<details class="cq-row-selector" open><summary><strong data-row-name>{{ __('Choose service') }}</strong><span>{{ __('Change service') }}</span></summary>
<x-select label="Service" name="lines[0][service_id]" required><option value="">{{ __('Choose service') }}</option>@foreach($services->where('active',1) as $service)<option value="{{ $service->id }}" data-name="{{ $service->name }}" data-code="{{ $service->code }}" data-price="{{ $service->price }}">{{ $service->name }} · {{ $money($service->price) }}</option>@endforeach<option value="other" data-price="0">{{ __('Other service') }}</option></x-select></details>
<div data-custom-service hidden><x-field label="New service name" name="lines[0][custom_name]" maxlength="160"/><x-field label="Custom service price" name="lines[0][custom_price]" :money="true"/></div>
<x-select label="Assign employee" name="lines[0][employee_id]" :data-default-value="$employee?->id??''"><option value="">{{ __('Assign later') }}</option>@foreach($employees as $person)<option value="{{ $person->id }}" @selected($person->user_id===$user->id)>{{ $person->user_id===$user->id?__('Me'):$person->name }}</option>@endforeach</x-select>
<div class="cq-row-price-options"><output class="cq-row-price" data-service-row-price aria-live="polite">—</output>
@if($manager)<details class="cq-advanced cq-line-options"><summary>{{ __('Change price') }}</summary><x-field label="Quoted price override" name="lines[0][quoted]"/><x-field label="Price override reason" name="lines[0][reason]"/></details>@endif</div>
<button type="button" class="cq-line-remove" aria-label="{{ __('Remove service') }}" title="{{ __('Remove service') }}" data-remove-service-line><span aria-hidden="true">×</span><span class="cq-sr-only">{{ __('Remove service') }}</span></button>
</div></div>
<button type="button" class="cq-link cq-add-line" onclick="window.cqAddLine()">{{ __('Add another service') }}</button>
<label class="cq-completion-choice"><input type="checkbox" name="finished" value="1"><span><strong>{{ __('These services are already finished') }}</strong><small>{{ __('Leave this off when the employee still needs to do the work.') }}</small></span></label>
</section>
</div>
<aside class="cq-checkout">
<div class="cq-checkout-heading"><h2>{{ __('Payment and save') }}</h2></div>
<p class="cq-checkout-total"><span>{{ __('Total') }}</span><strong data-service-total aria-live="polite">—</strong></p>
<x-select label="Payment" name="collect_now" data-entry-choice><option value="1">{{ __('Paid in full now') }}</option><option value="2">{{ __('Part paid now') }}</option><option value="0">{{ __('Pay later') }}</option></x-select>
<details class="cq-advanced cq-customer-panel" data-customer-details><summary>{{ __('Customer details') }} <small>{{ __('Optional for full payment') }}</small></summary>
<x-select label="Customer" name="customer_id"><option value="">{{ __('Walk-in or new customer') }}</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected((string)request('customer')===(string)$customer->id)>{{ $customer->name }} · {{ $customer->contact }}</option>@endforeach</x-select>
<div data-new-customer><x-field label="Customer name" name="customer[name]"/><x-field label="Phone or email" name="customer[contact]"/></div>
</details>
<x-field label="Amount paid" name="checkout[amount]" :money="true"/>
<div class="cq-checkout-method" data-entry-payment>
<x-select label="Payment method" name="checkout[method_id]" data-entry-choice>@foreach($methods as $method)<option value="{{ $method->id }}" data-kind="{{ $method->kind }}" data-reference="{{ $method->reference_required }}">{{ __($method->name) }}</option>@endforeach</x-select>
<x-field label="External reference" name="checkout[external_reference]"/>
<details class="cq-advanced" data-cash-change><summary>{{ __('Calculate cash change') }}</summary><x-field label="Cash tender" name="checkout[tendered]" :money="true"/><p class="cq-change-result">{{ __('Change to return') }} <output data-entry-change>—</output></p></details>
</div>
<x-cash-opening :open-session="$open_session" :embedded="true"/>
<x-sale-discount/>
<div class="cq-save-zone" data-entry-submit><p data-save-hint data-empty-hint="{{ __('Choose a service to begin.') }}" data-ready-hint="{{ __('Ready to save the order.') }}">{{ __('Choose a service to begin.') }}</p></div>
</aside>
</div>
</x-op>
