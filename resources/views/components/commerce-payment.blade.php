@props(['methods','refund'=>false,'settlements'=>[],'purchase'=>false,'amount'=>0,'openSession'=>null])
<div class="cq-payment-fields" data-commerce-payment data-payment-balance="{{ $amount }}" data-payment-precision="{{ (int)($displaySettings['precision']??2) }}" @if($refund) data-refund-payment @endif>
@if($refund)
<x-select label="Original payment" name="payment_id" required>
@foreach($settlements as $payment)@if(!$payment->original_id && $payment->direction===($purchase?-1:1) && $payment->refundable>0)
<option value="{{ $payment->id }}" data-maximum="{{ $payment->refundable }}" data-method-name="{{ __($payment->method_name) }}" data-kind="{{ $payment->method_kind }}" data-reference="{{ $payment->reference_required }}">{{ $payment->reference }} · {{ __($payment->method_name) }} · {{ __('Available to refund') }} {{ \App\Domain\Money::decimal($payment->refundable,(int)($displaySettings['precision']??2)) }}</option>
@endif @endforeach</x-select>
<x-field label="Payment method" name="refund_method" readonly/>
@else
<x-select label="Payment method" name="method_id" required>@foreach($methods as $method)<option value="{{ $method->id }}" data-kind="{{ $method->kind }}" data-reference="{{ $method->reference_required }}">{{ __($method->name) }}</option>@endforeach</x-select>
@endif
<x-field label="Payment amount" name="amount" :money="true" :value="$amount" required/>
<div class="cq-actions"><button type="button" class="cq-button secondary" data-pay-remaining>{{ __($refund?'Refund eligible amount':'Use remaining balance') }}</button><span>{{ __('You may enter a smaller actual payment.') }}</span></div>
@if(!$purchase && !$refund)<x-field label="Cash tender" name="tendered" :money="true" help="Enter the cash handed over. Change is calculated from tender minus payment."/>@endif
<x-field label="External reference" name="external_reference"/>
@if($refund)<x-field label="Return reason" name="reason" required/>@endif
@if(!$openSession && !$purchase)<p class="cq-notice-next" data-cash-warning>{{ __('Cash needs your open cash session.') }} <a class="cq-link" href="{{ \App\Filament\Pages\CashSessions::getUrl() }}" target="_blank" rel="noopener">{{ __('Open cash session') }}</a></p>@endif
</div>
