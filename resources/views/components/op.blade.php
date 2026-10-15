@props(['action','id'=>null,'label'=>'Save','returnTo'=>null,'compact'=>false])
@php
    $guided = !in_array($action,['clock-in','clock-out','start','complete']);
    $retry = old('_operation') === $action && (string) old('_record') === (string) $id;
    $validationMessages = array_map(fn($message)=>__($message), [
        'required' => 'Enter :field to continue.',
        'choice' => 'Choose :field to continue.',
        'email' => 'Enter a valid email address in :field, such as name@example.com.',
        'url' => 'Enter a valid web address in :field.',
        'min' => ':field must be at least :value.',
        'max' => ':field must be no more than :value.',
        'short' => ':field must contain at least :value characters.',
        'long' => ':field must contain no more than :value characters.',
        'invalid' => 'Check :field and enter a valid value.',
    ]);
    $guidance = match($action) {
        'purchase' => 'Choose the supplier and goods. This step creates the purchase only; receive goods and record payment separately.',
        'product-sale' => 'Choose available products and a customer. Review the total; confirming removes stock. Collect now or leave a named customer balance.',
        'purchase-receive' => 'Enter only the goods received now. Stock and supplier balance increase; no money is paid at this step.',
        'product-collect','supplier-pay' => 'Record only money actually received or paid. Use your open drawer for cash and a reference for noncash.',
        'product-return','purchase-return' => 'Check the original goods, quantity and reason. Returning goods changes stock and credit; returning money is a separate action.',
        'materials','material-consume' => 'Choose the service and enter the material actually used or wasted. This step changes stock, not the customer price.',
        'material-return' => 'Return only unused material from this original movement. Waste cannot be returned.',
        'draft','edit-draft' => 'Choose the customer and services. Review the draft before saving; no money is collected at this step.',
        'issue' => 'Choose how the customer will pay, then review the order before confirming.',
        'payment' => 'Enter the amount actually received and its payment method. Review the collection and change before confirming.',
        'refund-request','refund-approve','refund-cancel','disburse' => 'Check the original receipt, amount and reason. Approval and actually returning money are separate steps.',
        'open-session' => 'Choose your drawer and enter the cash physically present before you start collecting.',
        'close-session' => 'Count the cash physically present, compare it with expected cash, and explain any difference before closing.',
        'schedule','generate','publish' => 'Choose the employee and dated times, review the shifts, then confirm. Draft shifts must be published before employees see them.',
        'correction','correction-approve','correction-reject' => 'Check the actual work times and explain the correction. Original clock events are kept; a manager must approve changes.',
        default => 'Complete the required details. Review what will change before confirming.',
    };
@endphp
<form method="post" action="{{ route('operation',['action'=>$action,'id'=>$id]) }}" {{ $attributes->class(['cq-form']) }} data-operation="{{ $action }}" @if($compact) data-compact-guided @endif data-validation-messages="{{ json_encode($validationMessages) }}" @if($guided) data-guided data-wizard-labels="{{ json_encode(array_combine(['details','customer','supplier','items','services','payment','evidence','allocation','times','people','dates','reason','rules','identity','access','currency','cash','review','next','back','step'],array_map(fn($text)=>__($text),['Enter details','Choose a customer','Choose a supplier','Choose items and quantities','Choose the services','Payment terms','Payment evidence','Choose receipt allocations','Work times','Choose employees','Choose dates','Reason and status','Rules and options','Basic information','Account access','Currency and timezone','Cash count','Review and confirm','Next step','Previous step','Step']))) }}" @endif @if($retry) data-restore="{{ json_encode(session()->getOldInput()) }}" @endif>
    @csrf
    <input type="hidden" name="_operation" value="{{ $action }}">
    <input type="hidden" name="_record" value="{{ $id }}">
    <input type="hidden" name="return_to" value="{{ $returnTo ?? request()->getRequestUri() }}">
    <input type="hidden" name="request_key" value="{{ $retry ? old('request_key') : (string) Illuminate\Support\Str::uuid() }}">
    @if($guided)<div class="cq-form-guide"><p>{{ __($guidance) }}</p><ol aria-label="{{ __('Action steps') }}"><li data-step-details aria-current="step">{{ __('Enter details') }}</li><li data-step-review>{{ __('Review') }}</li></ol></div>@endif
    @if($retry&&$errors->any())<div class="cq-form-errors" role="alert"><strong>{{ __('Fix the issue below, review again, then confirm.') }}</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="cq-form-fields">{{ $slot }}</div>
    <div class="cq-wizard-status" hidden aria-live="polite" data-wizard-status></div><div class="cq-actions cq-wizard-controls" hidden><button type="button" class="cq-button secondary" data-wizard-back>{{ __('Previous step') }}</button><button type="button" class="cq-button" data-wizard-next>{{ __('Next step') }}</button></div>
    <button class="cq-button" type="submit" data-review-start>{{ __($label) }}</button>
    @if($guided)
    <section class="cq-confirm-panel" hidden tabindex="-1" aria-label="{{ __('Review and confirm') }}">
        <h4>{{ __('Review and confirm') }} · {{ __($label) }}</h4>
        <p>{{ __('Nothing has been saved yet. Check the details below, then confirm once.') }}</p>
        <p data-review-context></p><dl data-review-values></dl>
        <div class="cq-actions"><button type="button" class="cq-button secondary" data-review-back>{{ __('Back to details') }}</button><button type="submit" class="cq-button" data-review-confirm>{{ __('Confirm action') }}</button></div>
    </section>
    @endif
</form>
