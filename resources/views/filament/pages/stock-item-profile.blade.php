@php
    $retry = (string) old('_record') === (string) $item->id ? old('_operation') : null;
    $canSell = $item->active && $item->quantity > 0 && $user->canDo('product_sales') && in_array($item->kind, ['retail', 'both'], true);
    $canBuy = $item->active && $user->canDo('purchasing');
@endphp

<div class="cq-stock-profile cq-jump-target" id="item-{{ $item->id }}" tabindex="-1">
    <div class="cq-record-nav">
        <a class="cq-link" href="{{ \App\Filament\Pages\Inventory::getUrl(request()->only('q', 'items_page')) }}">{{ __('All stock items') }}</a>
        <div class="cq-actions">
            <a class="cq-link" href="#stock-item-controls">{{ __('Manage item') }}</a>
            <a class="cq-link" href="#stock-movements">{{ __('Stock movement history') }}</a>
        </div>
    </div>

    <x-record-header :title="$item->name" icon="heroicon-o-cube">
        <x-slot:details>
            <p>
                <bdi>{{ $item->code }}</bdi>
                <span>{{ __($itemTypes[$item->kind]) }}</span>
                <span @class(['cq-badge', 'warning' => !$item->active])>{{ __($item->active ? 'Active' : 'Inactive') }}</span>
            </p>
        </x-slot:details>
        @if($canSell || $canBuy)
            <x-slot:actions>
                @if($canSell)
                    <a class="cq-button" href="{{ \App\Filament\Pages\ProductSales::getUrl(['item' => $item->id]) }}">{{ __('Sell this item') }}</a>
                @endif
                @if($canBuy)
                    <a @class(['cq-button', 'secondary' => $canSell]) href="{{ \App\Filament\Pages\Purchasing::getUrl(['item' => $item->id]) }}">{{ __('Buy stock') }}</a>
                @endif
            </x-slot:actions>
        @endif
        <div @class(['cq-metric', 'cq-metric-attention' => $item->active && $item->quantity <= 0])>
            <dt>{{ __('Available stock') }}</dt>
            <dd><strong><bdi>{{ $quantity($item->quantity) }}</bdi> {{ __($item->unit) }}</strong></dd>
        </div>
        <div class="cq-metric">
            <dt>{{ __('Selling price') }}</dt>
            <dd><strong><bdi>{{ $money($item->price) }}</bdi></strong></dd>
        </div>
    </x-record-header>

    <section class="cq-card cq-record-section cq-jump-target" id="stock-item-controls">
        <h2>{{ __('Manage item') }}</h2>
        <details class="cq-detail" @if($retry === 'stock-item') open @endif>
            <summary>{{ __('Update item details') }}</summary>
            <x-op action="stock-item" :id="$item->id" label="Save item" :compact="true">
                <input type="hidden" name="code" value="{{ $item->code }}">
                <input type="hidden" name="unit" value="{{ $item->unit }}">
                <x-field label="Item name" name="name" :value="$item->name" required/>
                <x-select label="Item type" name="kind">
                    @foreach($itemTypes as $value => $label)
                        <option value="{{ $value }}" @selected($item->kind === $value)>{{ __($label) }}</option>
                    @endforeach
                </x-select>
                <x-field label="Selling price" name="price" :value="$item->price" :money="true" required/>
                <x-select label="Active" name="active">
                    <option value="1" @selected($item->active)>{{ __('Active') }}</option>
                    <option value="0" @selected(!$item->active)>{{ __('Inactive') }}</option>
                </x-select>
            </x-op>
        </details>
        <details class="cq-detail" @if($retry === 'stock-count') open @endif>
            <summary>{{ __('Correct stock') }}</summary>
            <p>{{ __('Use purchasing for supplier deliveries. An adjustment requires a reason; it never records money received or paid.') }}</p>
            <x-op action="stock-count" :id="$item->id" label="Save counted stock" :compact="true" data-stock-count data-expected="{{ \App\Domain\Money::decimal($item->quantity, 3) }}">
                <input type="hidden" name="expected_quantity" value="{{ \App\Domain\Money::decimal($item->quantity, 3) }}">
                <p>{{ __('Recorded stock') }}: {{ $quantity($item->quantity) }} {{ __($item->unit) }}</p>
                <x-field label="Counted quantity" name="counted_quantity" :value="\App\Domain\Money::decimal($item->quantity, 3)" inputmode="decimal" required/>
                <p class="cq-notice-next">{{ __('Stock difference') }}: <output dir="ltr" data-count-difference aria-live="polite">0</output> {{ __($item->unit) }}</p>
                <x-field label="Incoming unit cost" name="unit_cost" :money="true" help="Required when adding stock. Outgoing stock uses its current weighted-average cost."/>
                <x-field label="Adjustment reason" name="reason" required/>
            </x-op>
        </details>
        <details class="cq-detail" @if($retry === 'stock-adjust') open @endif>
            <summary>{{ __('Record opening stock') }}</summary>
            <x-op action="stock-adjust" :id="$item->id" label="Record opening stock" :compact="true">
                <input type="hidden" name="direction" value="in">
                <x-field label="Quantity" name="quantity" inputmode="decimal" required/>
                <x-field label="Incoming unit cost" name="unit_cost" :money="true" help="Required when adding stock. Outgoing stock uses its current weighted-average cost."/>
                <x-field label="Adjustment reason" name="reason" required/>
            </x-op>
        </details>
    </section>
</div>
