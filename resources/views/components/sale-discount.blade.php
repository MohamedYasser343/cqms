<details class="cq-sale-discount" data-sale-discount data-discount-label="{{ __('Discount') }}" data-discount-empty-label="{{ __('Add a discount') }}" data-discount-error-label="{{ __('Enter a valid discount that does not exceed the total. Percentages must be between 0 and 100.') }}" @if(old('discount.kind')) open @endif>
<summary><span data-discount-summary>{{ __('Add a discount') }}</span></summary>
<div class="cq-discount-fields">
<x-select label="Discount type" name="discount[kind]"><option value="">{{ __('No discount') }}</option><option value="fixed">{{ __('Fixed amount') }}</option><option value="percent">{{ __('Percentage') }}</option></x-select>
<x-field label="Discount amount" name="discount[amount]" :money="true" inputmode="decimal"/>
<x-field label="Discount percentage" name="discount[percent]" inputmode="decimal" placeholder="10"/>
<p class="cq-discount-error" data-discount-error role="alert" hidden>{{ __('Enter a valid discount that does not exceed the total. Percentages must be between 0 and 100.') }}</p>
<p class="cq-discount-free" data-discount-free role="status" hidden>{{ __('No payment is needed after this discount.') }}</p>
<dl class="cq-discount-breakdown" data-discount-breakdown hidden><div><dt>{{ __('Before discount') }}</dt><dd data-discount-subtotal>—</dd></div><div><dt>{{ __('Discount') }}</dt><dd data-discount-amount>—</dd></div></dl>
</div>
</details>
