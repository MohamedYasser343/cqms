@props(['items','purchase'=>false,'material'=>false,'record'=>null])
@php $stockSettings=$displaySettings; @endphp
<div class="cq-stock-lines" data-stock-lines data-stock-precision="{{ (int)($stockSettings['precision']??2) }}" data-stock-currency="{{ __($stockSettings['currency']??'') }}">
@foreach(old('_operation')===($material?'materials':($purchase?'purchase':'product-sale'))&&($record===null||(string)old('_record')===(string)$record)?old('lines',[[]]):[[]] as $index=>$input)
<div class="cq-grid" data-stock-line>
<x-select label="Stock item" name="lines[{{ $index }}][item_id]" required><option value="">{{ __('Choose an item') }}</option>@foreach($items->where('active',1)->filter(fn($item)=>$purchase||in_array($item->kind,$material?['material','both']:['retail','both'])) as $item)<option value="{{ $item->id }}" data-stock-price="{{ $item->price }}">{{ $item->name }} · {{ $item->unit }} · {{ __('Available stock') }} {{ \App\Domain\Money::decimal($item->quantity,3) }}@unless($purchase||$material) · {{ \App\Domain\Money::decimal($item->price,(int)($stockSettings['precision']??2)) }}@endunless</option>@endforeach</x-select>
<x-field label="Quantity" name="lines[{{ $index }}][quantity]" value="1" inputmode="decimal" required help="Use the item's stock unit. You may enter up to three decimal places."/>
@if($material)<x-select label="Usage type" name="lines[{{ $index }}][kind]" required><option value="consumption">{{ __('Used in service') }}</option><option value="waste">{{ __('Waste') }}</option></x-select>@endif
@if($purchase)<x-field label="Purchase unit price" name="lines[{{ $index }}][unit_price]" :money="true" required/>@endif
@unless($material)<p class="cq-line-total">{{ __('Line total') }}: <output data-stock-line-total>—</output></p>@endunless
<button type="button" class="cq-button secondary" data-remove-stock-line>{{ __('Remove item') }}</button>
</div>
@endforeach
@unless($material)<p class="cq-notice-next">{{ __($purchase?'Purchase total':'Product total') }}: <strong data-stock-total aria-live="polite">—</strong></p>@endunless
<button type="button" class="cq-button secondary" data-add-stock-line>{{ __('Add another item') }}</button>
</div>
