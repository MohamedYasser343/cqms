<x-filament-panels::page>
<div class="cq-shell">
@if(session('success'))<div class="cq-notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($customer)
<div class="cq-card"><a class="cq-link" href="{{ \App\Filament\Pages\Customers::getUrl() }}">{{ __('All customers') }}</a><h2>{{ $customer->name }}</h2><p><bdi>{{ $customer->contact }}</bdi></p>@if($customer->notes)<p>{{ $customer->notes }}</p>@endif
<div class="cq-grid">@foreach(['charge'=>'After returns/corrections','net_paid'=>'Net collected','due'=>'Remaining payment','refund_due'=>'Refund due'] as $key=>$label)<div class="cq-metric"><span>{{ __($label) }}</span><strong><bdi>{{ $money($summary[$key]) }}</bdi></strong></div>@endforeach</div>
<div class="cq-actions cq-customer-actions">
@if($user->canDo('orders'))<a class="cq-button" href="{{ \App\Filament\Pages\Orders::getUrl(['customer'=>$customer->id]) }}">{{ __('New service order') }}</a>@endif
@if($user->canDo('product_sales'))<a class="cq-button secondary" href="{{ \App\Filament\Pages\ProductSales::getUrl(['customer'=>$customer->id]) }}">{{ __('Sell products') }}</a>@endif
</div></div>
<div class="cq-card"><h2>{{ __('Customer transactions') }}</h2><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Sale') }}</th><th>{{ __('Customer and items') }}</th><th>{{ __('Total') }}</th><th>{{ __('Remaining payment') }}</th><th>{{ __('Refund due') }}</th></tr></thead><tbody>
@forelse($sales as $sale)<tr><td><a class="cq-link" href="{{ $sale->kind==='service'?\App\Filament\Pages\Orders::getUrl(['order'=>$sale->id]):\App\Filament\Pages\ProductSales::getUrl(['sale'=>$sale->id]) }}"><bdi>{{ $sale->reference }}</bdi></a><p>{{ __($sale->kind==='service'?'Services':'Products') }}</p></td><td>{{ $sale->items }}<p>{{ \App\Domain\LocalTime::display($sale->occurred_at) }}</p></td><td><bdi>{{ $money($sale->adjusted_total) }}</bdi></td><td><bdi>{{ $money($sale->due) }}</bdi></td><td><bdi>{{ $money($sale->refund_due) }}</bdi></td></tr>@empty<tr><td colspan="5">{{ __('No sales recorded yet.') }}</td></tr>@endforelse
</tbody></table></div>{{ $sales->links() }}</div>
<div class="cq-card"><h2>{{ __('Customer history') }}</h2><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Time') }}</th><th>{{ __('Action') }}</th><th>{{ __('Details') }}</th><th>{{ __('Amount') }}</th></tr></thead><tbody>@foreach($history as $event)<tr><td>{{ \App\Domain\LocalTime::display($event->time) }}</td><td><a class="cq-link" href="{{ $event->url }}">{{ __($event->event) }}</a></td><td>{{ $event->detail }}</td><td>@if($event->amount!==null)<bdi>{{ $money((int)$event->amount) }}</bdi>@else — @endif</td></tr>@endforeach</tbody></table></div>{{ $history->links() }}</div>
@else
<div class="cq-card"><h2>{{ __('Customers') }}</h2><form class="cq-page-filter" method="get"><x-field label="Search customers" name="search" :value="request('search','')"/><button class="cq-button" type="submit">{{ __('Search') }}</button></form>
<div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Customer') }}</th><th>{{ __('Phone or email') }}</th><th>{{ __('Actions') }}</th></tr></thead><tbody>@forelse($customers as $person)<tr><td>{{ $person->name }}</td><td><bdi>{{ $person->contact }}</bdi></td><td><a class="cq-button secondary" href="{{ \App\Filament\Pages\Customers::getUrl(['customer'=>$person->id]) }}">{{ __('Customer profile') }}</a></td></tr>@empty<tr><td colspan="3">{{ __('No customers found.') }}</td></tr>@endforelse</tbody></table></div>{{ $customers->links() }}</div>
@if($user->canDo('orders'))<details class="cq-card"><summary>{{ __('Add customer') }}</summary><x-op action="customer" label="Save customer"><x-field label="Customer name" name="name" required/><x-field label="Phone or email" name="contact" required/><x-field label="Notes" name="notes"/></x-op></details>@endif
@endif
</div>
</x-filament-panels::page>
