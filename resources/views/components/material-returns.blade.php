@props(['movements'])
@foreach($movements as $movement)
<details class="cq-detail"><summary>{{ __('Return unused material') }} · {{ $movement->name }} · {{ $movement->reference }} · {{ __('Available to return') }} {{ \App\Domain\Money::decimal($movement->remaining,3) }} {{ $movement->unit }}</summary>
<p class="cq-meta">{{ $movement->service_name }} · {{ \App\Domain\LocalTime::display($movement->posted_at) }} · {{ __('Original') }} #{{ $movement->id }}</p>
<x-op action="material-return" :id="$movement->id" label="Return unused material" :compact="true"><x-field label="Quantity returned" name="quantity" :value="rtrim(rtrim(\App\Domain\Money::decimal($movement->remaining,3),'0'),'.')" inputmode="decimal" required/><x-field label="Return reason" name="reason" :value="__('Unused material returned')" required/></x-op>
</details>
@endforeach
