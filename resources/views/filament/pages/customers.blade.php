<x-filament-panels::page>
    <div class="cq-shell cq-page-customers">
        @if(session('success'))
            <div class="cq-notice" role="status">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif

        @if($customer)
            <div class="cq-record-nav">
                <a class="cq-link" href="{{ \App\Filament\Pages\Customers::getUrl(request()->only('search', 'customers_page')) }}">{{ __('All customers') }}</a>
                <div class="cq-actions">
                    <a class="cq-link" href="#customer-transactions">{{ __('Customer transactions') }}</a>
                    <a class="cq-link" href="#customer-history">{{ __('Customer history') }}</a>
                </div>
            </div>
            <x-record-header :title="$customer->name" icon="heroicon-o-user">
                <x-slot:details>
                    @if($customer->contact)<p><bdi>{{ $customer->contact }}</bdi></p>@endif
                </x-slot:details>
                @if($user->canDo('orders') || $user->canDo('product_sales'))
                    <x-slot:actions>
                        @if($user->canDo('orders'))
                            <a class="cq-button" href="{{ \App\Filament\Pages\Orders::getUrl(['customer' => $customer->id]) }}">{{ __('New service order') }}</a>
                        @endif
                        @if($user->canDo('product_sales'))
                            <a class="cq-button secondary" href="{{ \App\Filament\Pages\ProductSales::getUrl(['customer' => $customer->id]) }}">{{ __('Sell products') }}</a>
                        @endif
                    </x-slot:actions>
                @endif
                @foreach(['due' => 'Remaining payment', 'refund_due' => 'Refund due', 'net_paid' => 'Net collected', 'charge' => 'After returns/corrections'] as $key => $label)
                    <div @class(['cq-metric', 'cq-metric-attention' => in_array($key, ['due', 'refund_due'], true) && $summary[$key] > 0])>
                        <dt>{{ __($label) }}</dt>
                        <dd><strong><bdi>{{ $money($summary[$key]) }}</bdi></strong></dd>
                    </div>
                @endforeach
            </x-record-header>
            @if($customer->notes)
                <section class="cq-card cq-record-notes">
                    <h2>{{ __('Customer notes') }}</h2>
                    <p dir="auto">{{ $customer->notes }}</p>
                </section>
            @endif

            <section class="cq-card cq-record-section cq-jump-target" id="customer-transactions">
                <h2>{{ __('Customer transactions') }}</h2>
                @if($sales->total())
                    <div class="cq-table-wrap">
                        <table class="cq-table cq-record-table" role="table">
                            <thead role="rowgroup"><tr role="row">
                                <th scope="col" role="columnheader">{{ __('Sale') }}</th>
                                <th scope="col" role="columnheader">{{ __('Items') }}</th>
                                <th scope="col" role="columnheader">{{ __('Total') }}</th>
                                <th scope="col" role="columnheader">{{ __('Remaining payment') }}</th>
                                <th scope="col" role="columnheader">{{ __('Refund due') }}</th>
                            </tr></thead>
                            <tbody role="rowgroup">
                            @foreach($sales as $sale)
                                @php
                                    $saleUrl = $sale->kind === 'service'
                                        ? \App\Filament\Pages\Orders::getUrl(['order' => $sale->id])
                                        : \App\Filament\Pages\ProductSales::getUrl(['sale' => $sale->id]);
                                @endphp
                                <tr role="row">
                                    <td role="cell" class="cq-record-cell-main">
                                        <a class="cq-link" href="{{ $saleUrl }}"><bdi>{{ $sale->reference }}</bdi></a>
                                        <small>{{ __($sale->kind === 'service' ? 'Services' : 'Products') }}</small>
                                    </td>
                                    <td role="cell" class="cq-record-cell-main">
                                        {{ $sale->items }}
                                        <small>{{ \App\Domain\LocalTime::display($sale->occurred_at) }}</small>
                                    </td>
                                    <td role="cell" data-label="{{ __('Total') }}"><bdi>{{ $money($sale->adjusted_total) }}</bdi></td>
                                    <td role="cell" data-label="{{ __('Remaining payment') }}"><bdi>{{ $money($sale->due) }}</bdi></td>
                                    <td role="cell" data-label="{{ __('Refund due') }}"><bdi>{{ $money($sale->refund_due) }}</bdi></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $sales->fragment('customer-transactions')->links() }}
                @else
                    <p class="cq-empty">{{ __('No sales recorded yet.') }}</p>
                @endif
            </section>

            <section class="cq-card cq-record-section cq-jump-target" id="customer-history">
                <h2>{{ __('Customer history') }}</h2>
                @if($history->total())
                    <div class="cq-table-wrap">
                        <table class="cq-table cq-record-table" role="table">
                            <thead role="rowgroup"><tr role="row">
                                <th scope="col" role="columnheader">{{ __('Action') }}</th>
                                <th scope="col" role="columnheader">{{ __('Details') }}</th>
                                <th scope="col" role="columnheader">{{ __('Time') }}</th>
                                <th scope="col" role="columnheader">{{ __('Amount') }}</th>
                            </tr></thead>
                            <tbody role="rowgroup">
                            @foreach($history as $event)
                                <tr role="row">
                                    <td role="cell" class="cq-record-cell-main"><a class="cq-link" href="{{ $event->url }}">{{ __($event->event) }}</a></td>
                                    <td role="cell" class="cq-record-cell-main">{{ $event->detail }}</td>
                                    <td role="cell" data-label="{{ __('Time') }}">{{ \App\Domain\LocalTime::display($event->time) }}</td>
                                    <td role="cell" data-label="{{ __('Amount') }}">@if($event->amount!==null)<bdi>{{ $money((int) $event->amount) }}</bdi>@else — @endif</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $history->fragment('customer-history')->links() }}
                @else
                    <p class="cq-empty">{{ __('No customer activity yet.') }}</p>
                @endif
            </section>
        @else
            <section class="cq-card cq-record-section">
                <div class="cq-section-heading cq-section-toolbar">
                    <h2>{{ __('Customer directory') }}</h2>
                    @if($user->canDo('orders'))
                        <a class="cq-button" href="#new-customer">{{ __('Add customer') }}</a>
                    @endif
                </div>
                <form class="cq-page-filter cq-record-filter" method="get">
                    <x-field label="Search customers" type="search" name="search" :value="request('search', '')" :placeholder="__('Name, phone or email')"/>
                    <button class="cq-button secondary" type="submit">{{ __('Search') }}</button>
                    @if(request()->filled('search'))
                        <a class="cq-link" href="{{ \App\Filament\Pages\Customers::getUrl() }}">{{ __('Clear search') }}</a>
                    @endif
                </form>
                @if($customers->total())
                    <div class="cq-table-wrap">
                        <table class="cq-table cq-record-table cq-customer-directory" role="table">
                            <thead role="rowgroup"><tr role="row">
                                <th scope="col" role="columnheader">{{ __('Customer') }}</th>
                                <th scope="col" role="columnheader">{{ __('Phone or email') }}</th>
                                <th scope="col" role="columnheader">{{ __('Actions') }}</th>
                            </tr></thead>
                            <tbody role="rowgroup">
                            @foreach($customers as $person)
                                @php $profileUrl = \App\Filament\Pages\Customers::getUrl(['customer' => $person->id] + request()->only('search', 'customers_page')); @endphp
                                <tr role="row">
                                    <td role="cell" class="cq-record-cell-main"><a class="cq-link" href="{{ $profileUrl }}"><bdi>{{ $person->name }}</bdi></a></td>
                                    <td role="cell" class="cq-record-cell-main"><bdi>{{ $person->contact }}</bdi></td>
                                    <td role="cell" class="cq-record-cell-main"><a class="cq-button secondary" href="{{ $profileUrl }}">{{ __('Customer profile') }}</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $customers->links() }}
                @else
                    <p class="cq-empty">{{ __(request()->filled('search') ? 'No customers found.' : 'No customers yet.') }}</p>
                @endif
            </section>
            @if($user->canDo('orders'))
                <details class="cq-card cq-jump-target" id="new-customer" @if(old('_operation')==='customer') open @endif>
                    <summary>{{ __('New customer details') }}</summary>
                    <x-op action="customer" label="Save customer">
                        <x-field label="Customer name" name="name" required/>
                        <x-field label="Phone or email" name="contact" required/>
                        <x-field label="Notes" name="notes"/>
                    </x-op>
                </details>
            @endif
        @endif
    </div>
</x-filament-panels::page>
