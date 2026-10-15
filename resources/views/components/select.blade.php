@props(['label','name','required'=>false,'help'=>null])
<label class="cq-field"><span>{{ __($label) }}</span><select aria-label="{{ __($label) }}" name="{{ $name }}" data-search-label="{{ __('Search choices for :field',['field'=>__($label)]) }}" @required($required) {{ $attributes }}>{{ $slot }}</select>@if($help)<x-help :text="$help"/>@endif</label>
