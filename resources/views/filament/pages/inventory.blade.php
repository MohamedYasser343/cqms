<x-filament-panels::page>
    <div class="cq-shell cq-page-commerce cq-page-inventory">
        @include('filament.pages.commerce-header', ['showNavigation' => !$user->canDo('inventory') || $itemDetails->isEmpty()])
        @php $itemTypes = ['retail' => 'Retail product', 'material' => 'Service material', 'both' => 'Product and material']; @endphp

        @if($user->canDo('inventory'))
            @foreach($itemDetails as $item)
                @include('filament.pages.stock-item-profile')
            @endforeach
        @endif

        <section class="cq-card cq-record-section">
            <div class="cq-section-heading cq-section-toolbar">
                <h2>{{ __('Stock directory') }}</h2>
                <div class="cq-actions">
                    @if($user->canDo('inventory'))
                        <a class="cq-button" href="#new-item">{{ __('Add item') }}</a>
                    @endif
                    @if($user->canDo('product_sales'))
                        <a class="cq-button secondary" href="{{ \App\Filament\Pages\ProductSales::getUrl() }}">{{ __('Sell products') }}</a>
                    @endif
                    @if($user->canDo('purchasing'))
                        <a class="cq-button secondary" href="{{ \App\Filament\Pages\Purchasing::getUrl() }}">{{ __('Record a purchase') }}</a>
                    @endif
                </div>
            </div>
            <form class="cq-page-filter cq-record-filter" action="{{ \App\Filament\Pages\Inventory::getUrl() }}" method="get">
                <x-field label="Find item by name or code" type="search" name="q" :value="request('q', '')"/>
                <button class="cq-button secondary" type="submit">{{ __('Search') }}</button>
                @if(request()->filled('q'))
                    <a class="cq-link" href="{{ \App\Filament\Pages\Inventory::getUrl() }}">{{ __('Clear search') }}</a>
                @endif
            </form>
            @if($items->isNotEmpty())
                <div class="cq-table-wrap">
                    <table class="cq-table cq-record-table" role="table">
                        <thead role="rowgroup"><tr role="row">
                            <th scope="col" role="columnheader">{{ __('Stock item') }}</th>
                            <th scope="col" role="columnheader">{{ __('Item type') }}</th>
                            <th scope="col" role="columnheader">{{ __('Available stock') }}</th>
                            <th scope="col" role="columnheader">{{ __('Selling price') }}</th>
                            <th scope="col" role="columnheader">{{ __('Actions') }}</th>
                        </tr></thead>
                        <tbody role="rowgroup">
                        @foreach($items as $item)
                            <tr role="row" data-stock-row="{{ $item->id }}">
                                <td role="cell" class="cq-record-cell-main">
                                    @if($user->canDo('inventory'))
                                        <a class="cq-link" href="{{ \App\Filament\Pages\Inventory::getUrl(['item' => $item->id, 'items_page' => request('items_page', 1), 'q' => request('q')]) }}#item-{{ $item->id }}"><bdi>{{ $item->name }}</bdi></a>
                                    @else
                                        <strong><bdi>{{ $item->name }}</bdi></strong>
                                    @endif
                                    <small><bdi>{{ $item->code }}</bdi></small>
                                </td>
                                <td role="cell" class="cq-record-cell-main">
                                    {{ __($itemTypes[$item->kind]) }}
                                    @unless($item->active)<small>{{ __('Inactive') }}</small>@endunless
                                </td>
                                <td role="cell" data-label="{{ __('Available stock') }}">
                                    <strong><bdi>{{ $quantity($item->quantity) }}</bdi> {{ __($item->unit) }}</strong>
                                    @if($item->active && $item->quantity <= 0)<small>{{ __('Out of stock') }}</small>@endif
                                </td>
                                <td role="cell" data-label="{{ __('Selling price') }}"><bdi>{{ $money($item->price) }}</bdi></td>
                                <td role="cell" class="cq-record-cell-main">
                                    <div class="cq-stock-actions">
                                        @if($item->active && $item->quantity > 0 && $user->canDo('product_sales') && in_array($item->kind, ['retail', 'both'], true))
                                            <a class="cq-button secondary" href="{{ \App\Filament\Pages\ProductSales::getUrl(['item' => $item->id]) }}">{{ __('Sell this item') }}</a>
                                        @endif
                                        @if($item->active && $user->canDo('purchasing'))
                                            <a class="cq-link" href="{{ \App\Filament\Pages\Purchasing::getUrl(['item' => $item->id]) }}">{{ __('Buy stock') }}</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="cq-empty">{{ __(request()->filled('q') ? 'No stock items match your search.' : 'No stock items yet.') }}</p>
            @endif
            {{ $items->links() }}
        </section>

        @if($user->canDo('inventory'))
            <details class="cq-card cq-jump-target" id="new-item" @if(old('_operation')==='stock-item' && !old('_record')) open @endif>
                <summary>{{ __('Add a product or material') }}</summary>
                <x-op action="stock-item" label="Add item">
                    <x-field label="Item name" name="name" required/>
                    <x-field label="Selling price" name="price" :money="true" value="0" required/>
                    <x-select label="Item type" name="kind">
                        @foreach($itemTypes as $value => $label)<option value="{{ $value }}">{{ __($label) }}</option>@endforeach
                    </x-select>
                    <details class="cq-advanced">
                        <summary>{{ __('More item details') }}</summary>
                        <x-field label="Item code" name="code"/>
                        <x-field label="Stock unit" name="unit" value="piece" list="stock-unit-options" required/>
                    </details>
                    <input type="hidden" name="active" value="1">
                </x-op>
            </details>
        @endif
        @if(($user->canDo('inventory') || $user->canDo('work')) && $consumptions->isNotEmpty())
            <details class="cq-card" @if(old('_operation')==='material-return'||request('returns_page')) open @endif>
                <summary>{{ __('Return unused material') }}</summary>
                <x-material-returns :movements="$consumptions"/>
                {{ $consumptions->links() }}
            </details>
        @endif

        <details class="cq-card cq-record-section cq-jump-target" id="stock-movements" @if(request('movements_page')) open @endif>
            <summary>{{ __('Stock movement history') }}</summary>
            <form class="cq-page-filter cq-record-filter" action="{{ \App\Filament\Pages\Inventory::getUrl() }}#stock-movements" method="get">
                <x-select label="Stock item" name="item">
                    <option value="">{{ __('All items') }}</option>
                    @foreach($movementItems as $item)
                        <option value="{{ $item->id }}" @selected((string)request('item')===(string)$item->id)>{{ $item->name }}</option>
                    @endforeach
                </x-select>
                <button class="cq-button secondary" type="submit">{{ __('Apply filters') }}</button>
            </form>
            @if($movements->isNotEmpty())
                <div class="cq-table-wrap">
                    <table class="cq-table cq-record-table" role="table">
                        <thead role="rowgroup"><tr role="row">
                            <th scope="col" role="columnheader">{{ __('Stock item') }}</th>
                            <th scope="col" role="columnheader">{{ __('Movement') }}</th>
                            <th scope="col" role="columnheader">{{ __('Quantity') }}</th>
                            <th scope="col" role="columnheader">{{ __('Reason') }}</th>
                            <th scope="col" role="columnheader">{{ __('Time') }}</th>
                        </tr></thead>
                        <tbody role="rowgroup">
                        @foreach($movements as $movement)
                            <tr role="row">
                                <td role="cell" class="cq-record-cell-main"><strong>{{ $movement->name }}</strong></td>
                                <td role="cell" class="cq-record-cell-main">{{ __($movement->kind) }} <bdi>#{{ $movement->id }}</bdi>
                                    @if($movement->origin_id)<small>{{ __('Original') }} <bdi>#{{ $movement->origin_id }}</bdi></small>@endif
                                </td>
                                <td role="cell" data-label="{{ __('Quantity') }}"><bdi>{{ $movement->quantity<0?'−':'+' }}{{ $quantity($movement->quantity) }}</bdi> {{ __($movement->unit) }}</td>
                                <td role="cell" data-label="{{ __('Reason') }}">{{ $movement->reason }}</td>
                                <td role="cell" class="cq-record-cell-main" data-label="{{ __('Time') }}">{{ \App\Domain\LocalTime::display($movement->posted_at) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="cq-empty">{{ __('No stock movements yet.') }}</p>
            @endif
            {{ $movements->fragment('stock-movements')->links() }}
        </details>
    </div>
    <datalist id="stock-unit-options"><option value="{{ __('piece') }}"><option value="{{ __('litre') }}"><option value="{{ __('kilogram') }}"></datalist>
</x-filament-panels::page>
