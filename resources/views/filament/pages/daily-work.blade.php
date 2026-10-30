<x-filament-panels::page>
<div class="cq-shell cq-daily">
@php $workLabels=['pending'=>'Waiting to start','in_progress'=>'In progress','completed'=>'Finished','canceled'=>'Canceled']; @endphp
@if(session('success'))<div class="cq-notice cq-saved-notice" role="status"><span>{{ session('saved_sale')?__('Saved to the sales log.'):session('success') }}</span>@if(session('saved_sale'))<a class="cq-link" href="#sales-log">{{ __('View sales log') }}</a>@endif @if(session('commerce_receipt'))<a class="cq-link cq-receipt-link" href="{{ route('commerce.print',['kind'=>'settlement','id'=>session('commerce_receipt')]) }}">{{ __('Print saved payment receipt') }}</a>@elseif(session('saved_sale.kind')==='service')<a class="cq-link" href="{{ url('/print/order/'.session('saved_sale.id')) }}">{{ __('Print order') }}</a>@endif</div>@endif
@if($errors->any())<div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="cq-daily-heading"><div><p>{{ $localNow->locale(app()->getLocale())->translatedFormat('l, d F') }}</p><h2>{{ $firstName!==''?__($greeting,['name'=>$firstName]):__('Welcome back') }}</h2><p class="cq-welcome-message">{{ $welcomeMessage }}</p></div>
<div class="cq-actions">@if($canClockIn)<x-op action="attendance-in" label="Record arrival" class="cq-arrival-form"/>@endif
@if($user->canDo('orders')||$user->canDo('product_sales')||$user->canDo('read'))<a class="cq-link" href="#sales-log">{{ __('Sales log') }}</a>@endif
@if($user->canDo('cash')&&$openSession)<a class="cq-button secondary" href="{{ \App\Filament\Pages\CashSessions::getUrl() }}">{{ __('Cash handover') }}</a>@endif</div></div>
<div class="cq-task-actions cq-daily-shortcuts">
@if($user->canDo('orders'))<a class="cq-task-action" href="{{ \App\Filament\Pages\Orders::getUrl() }}"><span class="cq-task-icon" aria-hidden="true">@svg('heroicon-o-document-plus', 'fi-icon')</span><span class="cq-task-copy"><strong>{{ __('New service order') }}</strong><span>{{ __('Choose services, assign work and take payment.') }}</span></span></a>@endif
@if($user->canDo('product_sales'))<a class="cq-task-action" href="{{ \App\Filament\Pages\ProductSales::getUrl() }}"><span class="cq-task-icon" aria-hidden="true">@svg('heroicon-o-shopping-bag', 'fi-icon')</span><span class="cq-task-copy"><strong>{{ __('Sell products') }}</strong><span>{{ __('Choose products and take payment.') }}</span></span></a>@endif
@if($user->canDo('purchasing'))<a class="cq-task-action" href="{{ \App\Filament\Pages\Purchasing::getUrl() }}"><span class="cq-task-icon" aria-hidden="true">@svg('heroicon-o-cube', 'fi-icon')</span><span class="cq-task-copy"><strong>{{ __('Record a purchase') }}</strong><span>{{ __('Add goods and record what you paid.') }}</span></span></a>@endif
</div>
@if($user->canDo('work'))
<section class="cq-work-section" aria-labelledby="cq-work-heading">
<div class="cq-section-heading"><h2 id="cq-work-heading">{{ __('Work to finish') }}</h2><a class="cq-link" href="{{ \App\Filament\Pages\MyWork::getUrl(['work_state'=>'completed']) }}">{{ __('Completed work') }}</a></div>
<div class="cq-work-grid">
@forelse($work as $line)
<div class="cq-card cq-work-card" data-work-state="{{ $line->state }}"><div class="cq-section-heading"><h3>{{ $line->name }}</h3><span class="cq-badge cq-state-{{ $line->state }}">{{ __($workLabels[$line->state]??$line->state) }}</span></div><div class="cq-work-identity"><strong>{{ $line->customer_name??__('Walk-in') }}</strong><span>{{ __('Assigned to') }}: {{ $line->employee_name??__('Unassigned') }}</span><bdi>{{ $line->reference }}</bdi></div>
<div class="cq-actions">@if($user->canDo('approve')||($employee&&$line->employee_id===$employee->id))@if($line->state==='pending')<x-op action="start" :id="$line->id" label="Start work"/>@endif<x-op action="finish-service" :id="$line->id" label="Finish service" :class="$line->state==='pending'?'cq-secondary-action':''"/>@endif</div>
@if($user->canDo('orders'))<details class="cq-detail"><summary>{{ __('Assign employee') }}</summary><x-op action="assign" :id="$line->id" label="Assign work"><x-select label="Assigned employee" name="employee_id"><option value="">{{ __('Unassigned') }}</option>@foreach($employees as $person)<option value="{{ $person->id }}" @selected($person->id===$line->employee_id)>{{ $person->name }}</option>@endforeach</x-select></x-op></details>@endif
@include('filament.pages.service-materials')
</div>
@empty<div class="cq-empty">{{ __('You’re all caught up, :name. No services are waiting for you.',['name'=>$firstName]) }}</div>@endforelse
</div>
@if(method_exists($work,'links')){{ $work->links() }}@endif
</section>
@endif
@if($user->canDo('orders')||$user->canDo('product_sales')||$user->canDo('read'))
<section class="cq-sales-log" id="sales-log">
<div class="cq-section-heading"><h2>{{ __('Sales log') }}</h2></div>
<form class="cq-page-filter cq-sales-search" method="get" action="{{ \App\Filament\Pages\Overview::getUrl() }}#sales-log">
<x-field label="Find a sale" name="sales_search" :value="request('sales_search','')" :placeholder="__('Sale number, customer, service or product')"/>
<x-select label="Sale type" name="sales_kind"><option value="">{{ __('All sales') }}</option><option value="service" @selected(request('sales_kind')==='service')>{{ __('Services') }}</option><option value="product" @selected(request('sales_kind')==='product')>{{ __('Products') }}</option></x-select>
<button class="cq-button" type="submit">{{ __('Search') }}</button>@if(request('sales_search')||request('sales_kind'))<a class="cq-link" href="{{ \App\Filament\Pages\Overview::getUrl() }}#sales-log">{{ __('Clear search') }}</a>@endif
</form>
<div class="cq-card"><div class="cq-table-wrap"><table class="cq-table cq-sales-table"><thead><tr><th>{{ __('Sale') }}</th><th>{{ __('Customer and items') }}</th><th>{{ __('Total') }}</th><th>{{ __('Payment') }}</th><th>{{ __('Actions') }}</th></tr></thead><tbody>
@forelse($salesLog as $sale)
@php $saleUrl=$sale->kind==='service'?\App\Filament\Pages\Orders::getUrl(['order'=>$sale->id]):\App\Filament\Pages\ProductSales::getUrl(['sale'=>$sale->id]); $saved=session('saved_sale'); @endphp
<tr data-sale-kind="{{ $sale->kind }}" data-sale-id="{{ $sale->id }}" @class(['cq-saved-sale'=>$saved&&$saved['kind']===$sale->kind&&(int)$saved['id']===$sale->id])>
<td><strong><bdi>{{ $sale->reference }}</bdi></strong><small>{{ __($sale->kind==='service'?'Services':'Products') }} · {{ \App\Domain\LocalTime::display($sale->occurred_at) }}</small></td>
<td><strong>{{ $sale->customer_name?:__('Walk-in') }}</strong><p class="cq-sale-items">{{ $sale->items }}</p></td>
<td data-label="{{ __('Total') }}"><bdi>{{ $money($sale->total) }}</bdi>@if($sale->adjusted_total!==$sale->total)<small>{{ __('After returns/corrections') }}: {{ $money($sale->adjusted_total) }}</small>@endif</td>
<td data-label="{{ __('Payment') }}">@if($sale->refund_due>0)<span class="cq-badge warning">{{ __('Refund due') }} · {{ $money($sale->refund_due) }}</span>@elseif($sale->due>0)<span class="cq-badge warning">{{ __('Remaining payment') }} · {{ $money($sale->due) }}</span>@else<span class="cq-badge">{{ __('Settled') }}</span>@endif</td>
<td><a class="cq-button secondary" href="{{ $saleUrl }}">{{ __('Open sale') }}</a></td>
</tr>
@empty<tr><td colspan="5">{{ request('sales_search')||request('sales_kind')?__('No matching sales. Try another search.'):__('No sales recorded yet.') }}</td></tr>@endforelse
</tbody></table></div>{{ $salesLog->fragment('sales-log')->links() }}</div>
</section>
@endif
</div>
</x-filament-panels::page>
