<div class="cq-card">
<h3>{{ __($isPurchase?'Recent purchases':'Recent product sales') }}</h3>
<form class="cq-page-filter">
<x-field :label="$isPurchase?'Find purchase by reference or supplier':'Find sale by reference or customer'" name="q" :value="request('q','')"/>
<x-select label="Needs attention" name="status"><option value="">{{ __('All records') }}</option><option value="due" @selected(request('status')==='due')>{{ __('Payment due') }}</option><option value="refund_due" @selected(request('status')==='refund_due')>{{ __('Refunds due') }}</option>@if($isPurchase)<option value="waiting" @selected(request('status')==='waiting')>{{ __('Waiting for receipt') }}</option>@endif</x-select>
<button class="cq-button">{{ __('Search') }}</button>
</form>
<div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Reference') }}</th><th>{{ __($isPurchase?'Supplier':'Customer') }}</th>@if($isPurchase)<th>{{ __('Goods status') }}</th>@endif<th>{{ __('Payment status') }}</th><th>{{ __('Next action') }}</th></tr></thead><tbody>
@forelse($documents as $document)
@php
$due=max(0,$document->charge-$document->net_paid);
$refundDue=max(0,$document->net_paid-$document->charge);
$url=$isPurchase?\App\Filament\Pages\Purchasing::getUrl(['purchase'=>$document->id]):\App\Filament\Pages\ProductSales::getUrl(['sale'=>$document->id]);
$nextAction=$refundDue>0?($isPurchase?'Record supplier refund':'Disburse product refund'):($isPurchase&&$document->remaining_quantity>0?'Receive goods':($due>0?($isPurchase?'Record supplier payment':'Collect product payment'):'View record'));
$canAct=$user->canDo($isPurchase?'purchasing':'product_sales');
if(!$canAct){$nextAction='View record';}
@endphp
<tr><td><a class="cq-link" href="{{ $url }}"><bdi>{{ $document->reference }}</bdi></a><br><small>{{ \App\Domain\LocalTime::display($document->posted_at) }}</small></td><td>{{ $isPurchase?$document->supplier_name:($document->customer_id?$document->customer_name:__('Walk-in')) }}</td>
@if($isPurchase)<td>{{ __($document->remaining_quantity===0?'Received in full':($document->received_quantity>0?'Partially received':'Waiting for receipt')) }}</td>@endif
<td>@if($refundDue>0){{ __('Refunds due') }} · {{ $money($refundDue) }}@elseif($due>0){{ __($document->net_paid>0?'Partially paid':'Payment due') }} · {{ $money($due) }}@else{{ __($isPurchase&&$document->received_quantity===0?'No received-goods balance':'Paid in full') }}@endif</td>
<td><a class="cq-link" href="{{ $url }}">{{ __($nextAction) }}</a></td></tr>
@empty<tr><td colspan="5">{{ __('No records yet.') }}</td></tr>@endforelse
</tbody></table></div>{{ $documents->links() }}
</div>
