@props(['label','name','type'=>'text','value'=>'','required'=>false,'help'=>null,'money'=>false])
@php
    $isMoney=$money||str_contains($label,'minor units')||in_array($label,['Quoted price override','Draft quoted override','Additional service price override']);
    $precision=(int)($displaySettings['precision']??2);
    $currency=$displaySettings['currency']??'';
    $help ??= match($label) {
        'Opening float (minor units)' => 'Enter the cash physically present before opening. This is not a sale.',
        'Counted cash (minor units)' => 'Enter your physical cash count. A difference from expected cash needs a reason.',
        'Payment amount (minor units)' => 'Enter the money received in normal currency units. Do not exceed the remaining balance.',
        'Cash tender (minor units)' => 'Enter the cash handed over. Change is calculated from tender minus payment.',
        'Deposit amount or percentage' => 'For a percentage deposit enter 30 for 30%. For a fixed deposit enter a normal currency amount.',
        'Correction reason','Schedule change reason','Refund reason' => 'Explain what happened in your own words so the manager can review it.',
        default => null,
    };
    $displayLabel=$isMoney?str_replace(' (minor units)','',$label):$label;
    if($isMoney){
        $name=str_contains($name,'[')?preg_replace('/\[([^\[\]]+)\]$/','[money__$1]',$name):'money__'.$name;
        $value=($value===null||$value==='')?'':\App\Domain\Money::decimal((int)$value,$precision);
        $type='text';
    }
@endphp
<label class="cq-field"><span>{{ __($displayLabel) }} @if($isMoney)<small>({{ __($currency) }})</small>@endif</span><input aria-label="{{ __($displayLabel) }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @required($required) @if($isMoney) inputmode="decimal" dir="ltr" @endif {{ $attributes }}>@if($help)<x-help :text="$help"/>@endif</label>
