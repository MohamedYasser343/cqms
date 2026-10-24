<x-filament-panels::page>
<link rel="stylesheet" href="{{ asset('cqms.css') }}?v={{ filemtime(public_path('cqms.css')) }}">
@php
    $money=fn($amount)=>__($settings['currency']??'—').' '.number_format($amount/(10**(int)($settings['precision']??2)),(int)($settings['precision']??2));
    $time=fn($value)=>\App\Domain\LocalTime::display($value);
@endphp
<div class="cq-shell">
@if(session('success'))<div class="cq-notice" role="status">{{ session('success') }}</div>@endif
@if(session('next_step'))<div class="cq-notice-next"><strong>{{ __('Your next step') }}</strong><p>{{ session('next_step') }}</p></div>@endif
@if($errors->any())<div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(empty($settings['currency'])&&empty($report_error))<div class="cq-errors">{{ __('Complete organization and currency setup in Administration before issuing orders.') }}</div>@endif

@if($section==='dashboard')
<div class="cq-hero"><div><div class="cq-eyebrow">{{ __('Cyber Queen · Operations workspace') }}</div><h2>{{ __('A clear view of your business.') }}</h2><p>{{ __('Keep customer work, collections and schedules in one place.') }}</p><p>{{ now(\App\Domain\LocalTime::zone())->locale(app()->getLocale())->translatedFormat('l, d F Y') }}</p></div><div class="cq-actions">@if($user->canDo('orders'))<a class="cq-button" href="/admin/orders">{{ __('New order') }}</a>@endif @if($user->canDo('view_schedule'))<a class="cq-button secondary" href="{{ route('filament.admin.pages.schedule') }}">{{ __('Weekly schedule') }}</a>@endif</div></div>
@if($user->canDo('reports')||$user->canDo('orders'))
<div class="cq-grid">
@foreach(['charge'=>'Service value','receipts'=>'Money collected','due'=>'Balance due','refund_due'=>'Refunds due'] as $metric=>$label)<div class="cq-metric"><span>{{ __($label) }}</span><strong class="cq-money">{{ $money($global_balances[$metric]) }}</strong></div>@endforeach
</div>
@if(!empty($commerceBalances))<div class="cq-card"><h3>{{ __('Inventory, purchasing and product sales') }}</h3><div class="cq-grid">@foreach($commerceBalances as $label=>$amount)<div class="cq-metric"><span>{{ __($label) }}</span><strong>{{ $money($amount) }}</strong></div>@endforeach</div><a class="cq-link" href="{{ \App\Filament\Pages\Reports::getUrl() }}#commerce-report">{{ __('View reports') }}</a></div>@endif
<div class="cq-card"><h3>{{ __('Orders needing attention') }}</h3><p>{{ __('Delivery and payment status are tracked independently.') }}</p>@include('filament.pages.order-table')</div>
@endif
@if($user->canDo('cash'))<div class="cq-card"><h3>{{ __('Your cash responsibility') }}</h3><p>{{ $open_session?__('Your drawer session is open.'):__('No cash session is open under your account.') }}</p><a class="cq-link" href="/admin/cash">{{ __('View cash sessions') }}</a></div>@endif
@endif

@if($section==='catalog')
<div class="cq-hero"><div><div class="cq-eyebrow">{{ __('Services') }}</div><h2>{{ __('Your catalog, ready for change.') }}</h2><p>{{ __('Add services at any time. Issued orders preserve their original name and price.') }}</p></div></div>
<div class="cq-card"><h3>{{ __('Add a service') }}</h3><p>{{ __('Enter prices in your normal currency amount, for example 150.50.') }}</p><x-op action="service" label="Add service"><x-field label="Service code" name="code" required/><x-field label="Service name" name="name" required/><x-field label="Price (minor units)" name="price" type="number" value="0" min="0" required/><x-field label="Category" name="category"/><x-field label="Duration (minutes)" name="duration" type="number" min="0"/><x-select label="Default payment policy" name="policy"><option value="flexible">{{ __('Flexible') }}</option><option value="before">{{ __('Before') }}</option><option value="after">{{ __('After') }}</option><option value="deposit">{{ __('Deposit') }}</option></x-select><input type="hidden" name="active" value="1"/><x-select label="Default deposit type" name="deposit_kind"><option value="fixed">{{ __('Fixed amount') }}</option><option value="percent">{{ __('Percentage') }}</option></x-select><x-field label="Default deposit amount or percentage" name="deposit_display" inputmode="decimal" value="0" min="0"/></x-op></div>
<div class="cq-card"><h3>{{ __('Service catalog') }}</h3>@forelse($services as $service)<details class="cq-detail"><summary>{{ $service->name }} · {{ $money($service->price) }} <span class="cq-badge">{{ $service->active?__('Active'):__('Retired') }}</span></summary><x-op action="service" :id="$service->id" label="Save service"><x-field label="Service code" name="code" :value="$service->code"/><x-field label="Service name" name="name" :value="$service->name"/><x-field label="Price (minor units)" name="price" type="number" :value="$service->price"/><x-field label="Category" name="category" :value="$service->category"/><x-field label="Duration (minutes)" name="duration" type="number" :value="$service->duration"/><x-select label="Default payment policy" name="policy">@foreach(['before','after','deposit','flexible'] as $policy)<option value="{{ $policy }}" @selected($service->policy===$policy)>{{ __(ucfirst($policy)) }}</option>@endforeach</x-select><x-select label="Availability" name="active"><option value="1" @selected($service->active)>{{ __('Active') }}</option><option value="0" @selected(!$service->active)>{{ __('Retired') }}</option></x-select><x-select label="Default deposit type" name="deposit_kind"><option value="fixed" @selected($service->deposit_kind==='fixed')>{{ __('Fixed amount') }}</option><option value="percent" @selected($service->deposit_kind==='percent')>{{ __('Percentage') }}</option></x-select><x-field label="Default deposit amount or percentage" name="deposit_display" inputmode="decimal" :value="\App\Domain\Money::decimal($service->deposit_value,$service->deposit_kind==='percent'?2:(int)($settings['precision']??2))"/></x-op></details>@empty<div class="cq-empty">{{ __('Add your first service to begin.') }}</div>@endforelse</div>
@endif

@if($section==='orders')
@if(!isset($order))
@if($user->canDo('orders')&&!request('history'))
@include('filament.pages.service-order-form')
@endif
<details class="cq-card" @if(request('history')||request('search')||request('orders_page')) open @endif><summary>{{ __('Find an order') }}</summary><form class="cq-page-filter"><input type="hidden" name="history" value="1"><x-field label="Find order or customer" name="search" :value="request('search')"/><button class="cq-button">{{ __('Search') }}</button></form>@include('filament.pages.order-table')</details>
@else
@if($user->canDo('orders')) @include('filament.pages.order-detail') @else @include('filament.pages.order-readonly') @endif
@endif
@endif

@if($section==='work')
<div class="cq-hero"><div><div class="cq-eyebrow">{{ __('Fulfillment') }}</div><h2>{{ __('My work') }}</h2><p>{{ __('Start assigned services when their payment gate is met. Completion leaves any unpaid balance visible.') }}</p></div></div>
<div class="cq-actions"><a class="cq-link" href="{{ \App\Filament\Pages\MyWork::getUrl() }}">{{ __('Current services') }}</a><a class="cq-link" href="{{ \App\Filament\Pages\MyWork::getUrl(['work_state'=>'completed']) }}">{{ __('Completed services and materials') }}</a></div>
<div class="cq-card">@forelse($work as $line)<div class="cq-detail"><h3>{{ $line->name }}</h3><p class="cq-meta">{{ $line->reference }} · {{ __($line->policy) }} · {{ __($line->state) }}</p>@unless($line->state==='completed')<x-op :action="$line->state==='pending'?'start':'complete'" :id="$line->id" :label="$line->state==='pending'?'Start work':'Complete work'">@if($manager)@endif</x-op>@endunless
@include('filament.pages.service-materials')
<details class="cq-detail"><summary>{{ __('Request cancellation or credit') }}</summary><x-op action="financial-request" :id="$line->id" label="Request service correction"><x-select label="Requested correction" name="kind"><option value="cancel">{{ __('Cancel work') }}</option><option value="credit">{{ __('Service credit') }}</option></x-select><x-field label="Requested credit amount (minor units)" name="amount" type="number"/><x-field label="Service correction reason" name="reason" required/></x-op></details></div>@empty<div class="cq-empty">{{ __('No pending work is assigned to you.') }}</div>@endforelse{{ $work->links() }}</div>
@endif

@if($section==='cash')
<div class="cq-hero"><div><div class="cq-eyebrow">{{ __('Drawer responsibility') }}</div><h2>{{ __('Cash sessions') }}</h2><p>{{ __('Reconcile the cash you handle.') }}</p></div></div>
@if(!$open_session)<div class="cq-card"><h3>{{ __('Open your cash session') }}</h3><x-op action="open-session" label="Open cash session"><x-select label="Cash drawer" name="drawer_id">@foreach($drawers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</x-select><x-field label="Opening float (minor units)" name="opening_float" type="number" min="0" value="0" required/></x-op></div>@endif
@foreach($sessions as $s)<div class="cq-card"><h3>{{ $s->drawer_name }} · {{ $s->cashier_name }}</h3><p><bdi>{{ $s->reference }}</bdi> · {{ __('Started') }} {{ $time($s->opened_at) }} <span class="cq-badge">{{ $s->closed_at?__('Closed'):__('Open') }}</span></p><div class="cq-grid">@foreach(['opening_float'=>'Opening float','expected'=>'Expected cash','counted'=>'Counted cash','variance'=>'Variance'] as $key=>$label)<div class="cq-metric"><span>{{ __($label) }}</span><strong>{{ $money($key==='expected'&&!$s->closed_at?\App\Domain\Ledger::expected($s->id):($s->$key??0)) }}</strong></div>@endforeach</div>
@php $movements=\Illuminate\Support\Facades\DB::table('cash_movements')->where('session_id',$s->id)->get();$commerceMovements=\Illuminate\Support\Facades\DB::table('commerce_settlements')->whereIn('movement_id',$movements->pluck('id'))->get()->keyBy('movement_id');$manualMovements=$movements->reject(fn($movement)=>$commerceMovements->has($movement->id)); @endphp
<div class="cq-guide">@foreach(['payment','refund','paid_in','paid_out','safe_drop'] as $kind)<span>{{ __($kind) }}: <bdi>{{ $money($manualMovements->where('kind',$kind)->sum('amount')) }}</bdi></span>@endforeach</div>
<table class="cq-table"><thead><tr><th>{{ __('Movement') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Posted') }}</th><th>{{ __('Reason') }}</th></tr></thead><tbody>@foreach($movements as $m)<tr><td>@if($commerceMovements->has($m->id))@php $transaction=$commerceMovements->get($m->id); @endphp<a class="cq-link" href="{{ route('commerce.print',['kind'=>'settlement','id'=>$transaction->id]) }}">{{ __($transaction->document_type==='sale'?($transaction->original_id?'Product refund paid':'Product collection'):($transaction->original_id?'Supplier refund received':'Supplier payment')) }}</a>@else{{ __($m->kind) }}@endif</td><td>{{ $money($m->direction*$m->amount) }}</td><td>{{ $time($m->posted_at) }}</td><td>{{ $m->reason }}</td></tr>@endforeach</tbody></table>
@if(!$s->closed_at)
@if($s->cashier_id===$user->id)<details class="cq-detail"><summary>{{ __('Record cash movement') }}</summary><x-op action="movement" :id="$s->id" label="Record movement"><x-select label="Movement type" name="kind"><option value="safe_drop">{{ __('Safe drop') }}</option>@if($manager)<option value="paid_in">{{ __('Paid in') }}</option><option value="paid_out">{{ __('Paid out') }}</option>@endif</x-select><x-field label="Movement amount (minor units)" name="amount" type="number" min="1" required/><x-field label="Movement category" name="category" required/><x-field label="Movement reason" name="reason" required/></x-op></details>@endif
<details class="cq-detail"><summary>{{ $s->cashier_id===$user->id?__('Close session'):__('Manager forced closure') }}</summary><x-op action="close-session" :id="$s->id" label="Close cash session"><x-field label="Counted cash (minor units)" name="counted" type="number" min="0" required/><x-field label="Variance or forced closure reason" name="reason"/></x-op></details>
@else<p class="cq-meta">{{ __('Closed') }} {{ $time($s->closed_at) }} · {{ $s->reason }}</p>@if($manager&&!\Illuminate\Support\Facades\DB::table('cash_reviews')->where('session_id',$s->id)->exists())<x-op action="review-session" :id="$s->id" label="Record variance review"><x-field label="Review comment" name="reason" required/></x-op>@endif<a class="cq-link" href="/print/session/{{ $s->id }}">{{ __('Print reconciliation') }}</a>@endif</div>@endforeach
@endif

@if($section==='schedule')
@include('filament.pages.staffing')
@endif
@if($section==='approvals')
@include('filament.pages.approvals')
@endif
@if($section==='administration')@include('filament.pages.administration')@endif
@if($section==='reports')@include('filament.pages.reports')@endif
@if($section==='audit')<div class="cq-card"><h3>{{ __('Audit trail') }}</h3><form class="cq-page-filter"><x-field label="Action search" name="search" :value="request('search')"/><button class="cq-button">{{ __('Search') }}</button></form><table class="cq-table"><thead><tr><th>{{ __('Time') }}</th><th>{{ __('Actor') }}</th><th>{{ __('Action') }}</th><th>{{ __('Record') }}</th><th>{{ __('Reason') }}</th></tr></thead><tbody>@foreach($events as $event)<tr><td>{{ $time($event->posted_at) }}</td><td>{{ $event->actor_name }}</td><td>{{ __($event->action) }}</td><td>{{ __($event->entity_type) }} #{{ $event->entity_id }}</td><td>{{ $event->reason }}@if($event->before_json||$event->after_json)<details><summary>{{ __('Changes') }}</summary><pre dir="ltr" style="max-width:400px;white-space:pre-wrap">{{ $event->before_json }}
→
{{ $event->after_json }}</pre></details>@endif</td></tr>@endforeach</tbody></table>{{ $events->links() }}</div>@endif
</div>
<script>
window.cqAddLine=function(){let container=document.getElementById('order-lines'),row=container.firstElementChild.cloneNode(true),index=container.children.length;row.querySelectorAll('[data-choice-search],.cq-field-error').forEach(el=>el.remove());row.querySelectorAll('[data-error-id]').forEach(el=>{el.removeAttribute('aria-describedby');el.removeAttribute('aria-invalid');delete el.dataset.errorId;});row.querySelectorAll('select').forEach(el=>{delete el.dataset.searchReady;Array.from(el.options).forEach(option=>option.hidden=false);});row.querySelectorAll('details').forEach(el=>el.open=false);row.querySelectorAll('input,select').forEach(el=>{el.name=el.name.replace(/lines\[\d+\]/,'lines['+index+']');el.value=el.dataset.defaultValue||'';});delete row.dataset.summaryValue;row.hidden=false;row.dataset.manual='1';container.appendChild(row);document.dispatchEvent(new Event('cqms:forms-updated'))};
</script>
</x-filament-panels::page>
