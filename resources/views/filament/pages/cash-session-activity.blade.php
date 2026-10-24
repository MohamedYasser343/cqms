@php
    $movements=\Illuminate\Support\Facades\DB::table('cash_movements')->where('session_id',$cashSession->id)->orderBy('id')->get();
    $commerceMovements=\Illuminate\Support\Facades\DB::table('commerce_settlements')->whereIn('movement_id',$movements->pluck('id'))->get()->keyBy('movement_id');
@endphp
<details class="cq-detail cq-cash-activity">
    <summary>{{ __('Cash activity and calculation') }} <span class="cq-meta">{{ $movements->count() }} {{ __('Records') }}</span></summary>
    <div class="cq-cash-breakdown">
        @foreach(['Opening float'=>$cashSession->opening_float,'Cash added'=>$movements->where('direction',1)->sum('amount'),'Cash taken out'=>$movements->where('direction',-1)->sum('amount')] as $label=>$amount)
            <div><span>{{ __($label) }}</span><strong><bdi>{{ $money($amount) }}</bdi></strong></div>
        @endforeach
    </div>
    <div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Movement') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Posted') }}</th><th>{{ __('Reason') }}</th></tr></thead><tbody>
    @forelse($movements as $movement)
        <tr><td>@if($commerceMovements->has($movement->id))@php $transaction=$commerceMovements->get($movement->id); @endphp<a class="cq-link" href="{{ route('commerce.print',['kind'=>'settlement','id'=>$transaction->id]) }}">{{ __($transaction->document_type==='sale'?($transaction->original_id?'Product refund paid':'Product collection'):($transaction->original_id?'Supplier refund received':'Supplier payment')) }}</a>@else{{ __($movement->kind) }}@endif</td><td><bdi>{{ $money($movement->direction*$movement->amount) }}</bdi></td><td>{{ $time($movement->posted_at) }}</td><td>{{ $movement->reason }}</td></tr>
    @empty<tr><td colspan="4">{{ __('No cash movements yet.') }}</td></tr>@endforelse
    </tbody></table></div>
</details>
