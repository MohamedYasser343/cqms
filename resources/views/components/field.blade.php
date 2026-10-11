@props(['label','name','type'=>'text','value'=>'','required'=>false,'help'=>null,'money'=>false])
@php
    $isMoney=$money||str_contains($label,'minor units')||in_array($label,['Quoted price override','Draft quoted override','Additional service price override']);
    $precision=(int)(\Illuminate\Support\Facades\DB::table('settings')->where('key','precision')->value('value')??2);
    $currency=\Illuminate\Support\Facades\DB::table('settings')->where('key','currency')->value('value');
    $displayLabel=$isMoney?str_replace(' (minor units)','',$label):$label;
    if($isMoney){
        $name=str_contains($name,'[')?preg_replace('/\[([^\[\]]+)\]$/','[money__$1]',$name):'money__'.$name;
        $value=($value===null||$value==='')?'':\App\Domain\Money::decimal((int)$value,$precision);
        $type='text';
    }
@endphp
<label class="cq-field"><span>{{ __($displayLabel) }} @if($isMoney)<small>({{ __($currency) }})</small>@endif</span><input aria-label="{{ __($displayLabel) }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name,$value) }}" @required($required) @if($isMoney) inputmode="decimal" dir="ltr" @endif {{ $attributes }}>@if($help)<small>{{ __($help) }}</small>@endif</label>
