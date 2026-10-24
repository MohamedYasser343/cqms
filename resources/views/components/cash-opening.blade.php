@props(['openSession'=>null,'embedded'=>false])
@if(auth()->user()->canDo('cash')&&!$openSession)
@if($embedded)
@php $drawers=\Illuminate\Support\Facades\DB::table('drawers')->where('active',1)->orderBy('name')->get(); @endphp
<section class="cq-cash-checkout" data-checkout-cash>
<h3>{{ __('Cash drawer') }}</h3>
<p>{{ __('Enter the cash already in the drawer before this transaction. The drawer and payment are saved together.') }}</p>
@if($drawers->count()===1)
<p class="cq-meta">{{ $drawers->first()->name }}</p>
@else
<x-select label="Cash drawer" name="checkout[drawer_id]"><option value="">{{ __('Choose cash drawer') }}</option>@foreach($drawers as $drawer)<option value="{{ $drawer->id }}">{{ $drawer->name }}</option>@endforeach</x-select>
@endif
<x-field label="Opening float (minor units)" name="checkout[opening_float]" :money="true"/>
</section>
@else
<details class="cq-card" data-inline-cash-container id="cash-opening"><summary>{{ __('Open cash drawer') }}</summary><p>{{ __('Enter the cash already in the drawer. Do this once when you start handling cash.') }}</p>
<x-op action="open-session" label="Open cash session" data-inline-cash :data-saved-label="__('Cash drawer is open')">
<x-select label="Cash drawer" name="drawer_id" required>@foreach(\Illuminate\Support\Facades\DB::table('drawers')->where('active',1)->orderBy('name')->get() as $drawer)<option value="{{ $drawer->id }}">{{ $drawer->name }}</option>@endforeach</x-select>
<x-field label="Opening float (minor units)" name="opening_float" :money="true" value="0" required/>
</x-op>
</details>
@endif
@endif
