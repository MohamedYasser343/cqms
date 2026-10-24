@php
$canEdit=$user->canDo($isPurchase?'purchasing':'product_sales');
$canReturn=$user->canDo($isPurchase?'purchasing':'inventory');
@endphp
<div class="cq-card"><h3><bdi>{{ $selected->reference }}</bdi> · {{ $isPurchase?$selected->supplier_name:($selected->customer_id?$selected->customer_name:__('Walk-in')) }}</h3>
@if($isPurchase)<p class="cq-badge">{{ __($lines->every(fn($line)=>$line->received===$line->quantity)?'Received in full':($lines->sum('received')>0?'Partially received':'Waiting for receipt')) }}</p>@endif
<a class="cq-link" href="{{ route('commerce.print',['kind'=>$isPurchase?'purchase':'sale','id'=>$selected->id]) }}">{{ __('Print goods document') }}</a>
@if($isPurchase)<p class="cq-notice-next">{{ __('Purchase total') }}: <strong>{{ $money($lines->sum('amount')) }}</strong></p>@endif
@if(!$isPurchase || $lines->sum('received')>0)
<div class="cq-grid cq-outcome-metrics"><div class="cq-metric"><span>{{ __($isPurchase?'Received goods value':'Total') }}</span><strong>{{ $money($balance['charge']) }}</strong></div><div class="cq-metric {{ $balance['due']>0?'cq-balance-due':'cq-balance-settled' }}"><span>{{ __('Remaining payment') }}</span><strong>{{ $money($balance['due']) }}</strong></div>@if($balance['refund_due']>0)<div class="cq-metric cq-balance-due"><span>{{ __($isPurchase?'Supplier owes back':'Refunds due') }}</span><strong>{{ $money($balance['refund_due']) }}</strong></div>@endif</div>
<details class="cq-financial-details"><summary>{{ __('Payment totals') }}</summary><p>{{ __($isPurchase?'Net paid to supplier':'Net customer collections') }}: <strong>{{ $money($balance['net_paid']) }}</strong></p></details>
@endif
<p class="cq-notice-next">{{ $balance['refund_due']>0?__($isPurchase?'Record the supplier refund only when money is actually returned.':'Return the money owed using the original receipt.'):($isPurchase && $lines->contains(fn($line)=>$line->quantity>$line->received)?__('Receive the remaining goods when they arrive. Payment is recorded separately.'):($balance['due']>0?__($isPurchase?'Record actual supplier payment when you pay.':'Collect the remaining customer balance when paid.'):__('The current financial balance is settled.'))) }}</p>
<div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Stock item') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Unit price') }}</th><th>{{ __('Amount') }}</th>@if($isPurchase)<th>{{ __('Received') }}</th>@endif<th>{{ __('Returned') }}</th></tr></thead><tbody>@foreach($lines as $line)<tr><td>{{ $line->name }}</td><td>{{ $quantity($line->quantity) }} {{ $line->unit }}</td><td><bdi>{{ $money($line->unit_price) }}</bdi></td><td><bdi>{{ $money($line->amount) }}</bdi></td>@if($isPurchase)<td>{{ $quantity($line->received) }}</td>@endif<td>{{ $quantity($line->returned) }}</td></tr>@endforeach</tbody></table></div></div>
@if($isPurchase&&$canEdit&&$lines->contains(fn($line)=>$line->quantity>$line->received))
<details class="cq-card" @if($balance['refund_due']===0) open @endif><summary>{{ __('Receive goods') }}</summary><x-op action="purchase-receive" :id="$selected->id" label="Receive goods" :compact="true">
<div class="cq-delivery-lines"><button type="button" class="cq-button secondary" data-receive-all>{{ __('Receive all remaining') }}</button>
@foreach($lines as $index=>$line)@if($line->quantity>$line->received)
<div class="cq-line-form"><strong>{{ $line->name }} · {{ __('Waiting for receipt') }} {{ $quantity($line->quantity-$line->received) }} {{ $line->unit }}</strong>
<input type="hidden" name="lines[{{ $index }}][line_id]" value="{{ $line->id }}">
<x-field :label="__('Quantity received').' — '.$line->name" name="lines[{{ $index }}][quantity]" value="0" inputmode="decimal" :data-remaining="\App\Domain\Money::decimal($line->quantity-$line->received,3)"/>
</div>@endif @endforeach</div>
</x-op></details>
@endif
@if($canEdit && $balance['due']>0)
<details class="cq-card" @if(!$isPurchase || !$lines->contains(fn($line)=>$line->quantity>$line->received)) open @endif><summary>{{ __($isPurchase?'Record supplier payment':'Collect product payment') }}</summary><x-op :action="$isPurchase?'supplier-pay':'product-collect'" :id="$selected->id" :compact="true" :label="$isPurchase?'Record supplier payment':'Collect product payment'"><x-commerce-payment :methods="$methods" :purchase="$isPurchase" :amount="$balance['due']" :open-session="$openSession"/></x-op></details>
@endif
@if($canReturn && $lines->contains(fn($line)=>$line->received>$line->returned))
<details class="cq-card" @if(in_array(old('_operation'),['purchase-return','product-return'])) open @endif><summary>{{ __($isPurchase?'Return goods to supplier':'Approve product return') }}</summary><p>{{ __($isPurchase?'Returning goods removes stock and reduces the supplier balance. Any supplier refund is recorded separately.':'Manager confirmation credits the original product price. Choose whether the goods are suitable to put back in stock; returning money is a separate action.') }}</p><x-op :action="$isPurchase?'purchase-return':'product-return'" :id="$selected->id" :compact="true" :label="$isPurchase?'Return goods to supplier':'Approve product return'"><div class="cq-return-lines" data-return-lines data-return-precision="{{ (int)($settings['precision']??2) }}" data-return-currency="{{ __($settings['currency']??'') }}">
@foreach($lines as $index=>$line)@if($line->received>$line->returned)
<div class="cq-line-form" data-return-row data-original-quantity="{{ $line->quantity }}" data-original-amount="{{ $line->amount }}" data-already-returned="{{ $line->returned }}" data-previous-credit="{{ $events->where('line_id',$line->id)->sum('amount') }}">
<strong>{{ $line->name }} · {{ __('Eligible return') }} {{ $quantity($line->received-$line->returned) }} {{ $line->unit }} · {{ $money($line->unit_price) }}</strong>
<input type="hidden" name="lines[{{ $index }}][line_id]" value="{{ $line->id }}">
<x-field :label="__('Quantity returned').' — '.$line->name" name="lines[{{ $index }}][quantity]" value="0" inputmode="decimal" data-return-quantity/>
@unless($isPurchase)<x-select :label="__('Return handling').' — '.$line->name" name="lines[{{ $index }}][disposition]"><option value="">{{ __('Choose return handling') }}</option><option value="restock">{{ __('Put back in stock') }}</option><option value="discard">{{ __('Damaged — do not restock') }}</option></x-select>@endunless
</div>@endif @endforeach
<p class="cq-notice-next">{{ __('Return credit') }}: <strong data-return-total aria-live="polite">—</strong></p>
</div><x-field label="Return reason" name="reason" required/></x-op></details>
@endif
@if($canEdit&&$balance['refund_due']>0)
<details class="cq-card" open><summary>{{ __($isPurchase?'Record supplier refund':'Disburse product refund') }}</summary><x-op :action="$isPurchase?'supplier-refund':'product-refund'" :id="$selected->id" :compact="true" :label="$isPurchase?'Record supplier refund':'Disburse product refund'"><x-commerce-payment :methods="$methods" :refund="true" :purchase="$isPurchase" :settlements="$settlements" :amount="$balance['refund_due']" :open-session="$openSession"/></x-op></details>
@endif
<details class="cq-card"><summary>{{ __('Payment and return history') }}</summary><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Payment method') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Time') }}</th></tr></thead><tbody>@foreach($settlements as $payment)<tr><td><a class="cq-link" href="{{ route('commerce.print',['kind'=>'settlement','id'=>$payment->id]) }}"><bdi>{{ $payment->reference }}</bdi></a>@if($payment->original_id) · {{ __('Original') }} #{{ $payment->original_id }}@endif</td><td>{{ __($payment->method_name) }}</td><td><bdi>{{ $payment->direction>0?'+':'−' }}{{ $money($payment->amount) }}</bdi></td><td>{{ \App\Domain\LocalTime::display($payment->posted_at) }}</td></tr>@endforeach</tbody></table></div>@foreach($receiptEvents as $receipt)<p>{{ __('Received') }} {{ $quantity($receipt->quantity) }} · {{ $lines->firstWhere('id',$receipt->line_id)?->name }} · #{{ $receipt->id }} · {{ \App\Domain\LocalTime::display($receipt->posted_at) }}</p>@endforeach @foreach($events as $event)<p>{{ __('Returned') }} {{ $quantity($event->quantity) }} · {{ $event->reason }} · {{ \App\Domain\LocalTime::display($event->posted_at) }}@if(isset($event->disposition)) · {{ __($event->disposition==='restock'?'Put back in stock':'Damaged — do not restock') }}@endif</p>@endforeach</details>
