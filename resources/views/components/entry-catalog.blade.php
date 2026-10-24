@props(['service'=>false])
<section class="cq-picker" data-entry-catalog data-choices-label="{{ __('Choices') }}" data-add-label="{{ __('Add :item') }}" data-stock-label="{{ __('Available stock') }}" data-unavailable-label="{{ __('Out of stock') }}" hidden>
    <div class="cq-picker-heading"><div><h2>{{ __($service?'Choose services':'Choose products') }}</h2></div><span class="cq-picker-hint">{{ __('Tap an item to add it') }}</span></div>
    <label class="cq-catalog-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg><input type="search" data-catalog-search aria-label="{{ __($service?'Search services':'Search products') }}" placeholder="{{ __($service?'Search services by name':'Search products by name or code') }}" autocomplete="off"></label>
    <div class="cq-catalog-grid" data-catalog-grid></div>
    <p class="cq-catalog-empty" data-catalog-empty hidden>{{ __('No matching items. Try another name.') }}</p>
    <button class="cq-link cq-catalog-more" type="button" data-catalog-more hidden>{{ __('Show more items') }}</button>
    <p class="cq-sr-only" role="status" data-catalog-status></p>
</section>
