@props(['label','name','required'=>false])
<label class="cq-field"><span>{{ __($label) }}</span><select aria-label="{{ __($label) }}" name="{{ $name }}" @required($required) {{ $attributes }}>{{ $slot }}</select></label>
