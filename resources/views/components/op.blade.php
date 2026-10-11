@props(['action','id'=>null,'label'=>'Save','returnTo'=>null])
<form method="post" action="{{ route('operation',['action'=>$action,'id'=>$id]) }}" {{ $attributes->class(['cq-form']) }}>
    @csrf
    <input type="hidden" name="return_to" value="{{ $returnTo ?? request()->getRequestUri() }}">
    <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
    {{ $slot }}
    <button class="cq-button" type="submit">{{ __($label) }}</button>
</form>
