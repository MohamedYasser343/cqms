<x-filament-panels::page>
<div class="cq-shell">
@include('filament.pages.commerce-header')
<div class="cq-daily-heading"><h2>{{ __('Available stock') }}</h2><div class="cq-actions">@if($user->canDo('product_sales'))<a class="cq-button" href="{{ \App\Filament\Pages\ProductSales::getUrl() }}">{{ __('Sell products') }}</a>@endif @if($user->canDo('purchasing'))<a class="cq-button secondary" href="{{ \App\Filament\Pages\Purchasing::getUrl() }}">{{ __('Record a purchase') }}</a>@endif @if($user->canDo('inventory'))<a class="cq-link" href="#new-item">{{ __('Add item') }}</a>@endif</div></div>
<div class="cq-card"><form class="cq-page-filter"><x-field label="Find item by name or code" name="q" :value="request('q','')"/><button class="cq-button">{{ __('Search') }}</button></form></div>
@if($items->isEmpty())<div class="cq-notice">{{ __('No stock items yet. Start by adding a product or service material.') }}</div>@endif
@if($user->canDo('inventory'))
<details class="cq-card" id="new-item" @if(old('_operation')==='stock-item') open @endif><summary>{{ __('Add a product or material') }}</summary>
<x-op action="stock-item" label="Add item"><x-field label="Item name" name="name" required/><x-field label="Selling price" name="price" :money="true" value="0" required/><x-select label="Item type" name="kind"><option value="retail">{{ __('Retail product') }}</option><option value="material">{{ __('Service material') }}</option><option value="both">{{ __('Product and material') }}</option></x-select><details class="cq-advanced"><summary>{{ __('More item details') }}</summary><x-field label="Item code" name="code"/><x-field label="Stock unit" name="unit" value="piece" list="stock-unit-options" required/></details><input type="hidden" name="active" value="1"></x-op></details>
@endif
<div class="cq-card"><div class="cq-table-wrap"><table class="cq-table cq-stock-table"><thead><tr><th>{{ __('Stock item') }}</th><th>{{ __('Item type') }}</th><th>{{ __('Available stock') }}</th><th>{{ __('Selling price') }}</th><th>{{ __('Actions') }}</th></tr></thead><tbody>@forelse($items as $item)<tr data-stock-row="{{ $item->id }}"><td>@if($user->canDo('inventory'))<a class="cq-link" href="{{ \App\Filament\Pages\Inventory::getUrl(['item'=>$item->id,'items_page'=>request('items_page',1),'q'=>request('q')]) }}#item-{{ $item->id }}">{{ $item->name }}</a>@else{{ $item->name }}@endif@unless($item->active) · {{ __('Inactive') }}@endunless</td><td>{{ __(['retail'=>'Retail product','material'=>'Service material','both'=>'Product and material'][$item->kind]) }}</td><td data-label="{{ __('Available stock') }}"><bdi>{{ $quantity($item->quantity) }}</bdi> {{ __($item->unit) }}</td><td data-label="{{ __('Selling price') }}"><bdi>{{ $money($item->price) }}</bdi></td><td><div class="cq-stock-actions">@if($item->active&&$item->quantity>0&&$user->canDo('product_sales')&&in_array($item->kind,['retail','both']))<a class="cq-button secondary" href="{{ \App\Filament\Pages\ProductSales::getUrl(['item'=>$item->id]) }}">{{ __('Sell this item') }}</a>@endif @if($item->active&&$user->canDo('purchasing'))<a class="cq-link" href="{{ \App\Filament\Pages\Purchasing::getUrl(['item'=>$item->id]) }}">{{ __('Buy stock') }}</a>@endif</div></td></tr>@empty<tr><td>{{ __('No records yet.') }}</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</div>

@foreach($itemDetails as $item)
@if($user->canDo('inventory'))
<details class="cq-card" id="item-{{ $item->id }}" open><summary>{{ $item->name }} · {{ $quantity($item->quantity) }} {{ $item->unit }}</summary>
@if($user->canDo('inventory'))
<details class="cq-detail"><summary>{{ __('Update item details') }}</summary><x-op action="stock-item" :id="$item->id" label="Save item" :compact="true"><input type="hidden" name="code" value="{{ $item->code }}"><input type="hidden" name="unit" value="{{ $item->unit }}"><x-field label="Item name" name="name" :value="$item->name" required/><x-select label="Item type" name="kind">@foreach(['retail'=>'Retail product','material'=>'Service material','both'=>'Product and material'] as $value=>$label)<option value="{{ $value }}" @selected($item->kind===$value)>{{ __($label) }}</option>@endforeach</x-select><x-field label="Selling price" name="price" :value="$item->price" :money="true" required/><x-select label="Active" name="active"><option value="1" @selected($item->active)>{{ __('Active') }}</option><option value="0" @selected(!$item->active)>{{ __('Inactive') }}</option></x-select></x-op>
</details><details class="cq-detail"><summary>{{ __('Correct stock') }}</summary><p>{{ __('Use purchasing for supplier deliveries. An adjustment requires a reason; it never records money received or paid.') }}</p>
<x-op action="stock-count" :id="$item->id" label="Save counted stock" :compact="true" data-stock-count data-expected="{{ \App\Domain\Money::decimal($item->quantity,3) }}">
<input type="hidden" name="expected_quantity" value="{{ \App\Domain\Money::decimal($item->quantity,3) }}">
<p>{{ __('Recorded stock') }}: {{ $quantity($item->quantity) }} {{ $item->unit }}</p>
<x-field label="Counted quantity" name="counted_quantity" :value="\App\Domain\Money::decimal($item->quantity,3)" inputmode="decimal" required/>
<p class="cq-notice-next">{{ __('Stock difference') }}: <output dir="ltr" data-count-difference aria-live="polite">0</output> {{ $item->unit }}</p>
<x-field label="Incoming unit cost" name="unit_cost" :money="true" help="Required when adding stock. Outgoing stock uses its current weighted-average cost."/>
<x-field label="Adjustment reason" name="reason" required/>
</x-op></details>
<details class="cq-detail"><summary>{{ __('Record opening stock') }}</summary><x-op action="stock-adjust" :id="$item->id" label="Record opening stock" :compact="true"><input type="hidden" name="direction" value="in"><x-field label="Quantity" name="quantity" inputmode="decimal" required/><x-field label="Incoming unit cost" name="unit_cost" :money="true" help="Required when adding stock. Outgoing stock uses its current weighted-average cost."/><x-field label="Adjustment reason" name="reason" required/></x-op></details>
@endif

</details>
@endif
@endforeach
@if(($user->canDo('inventory')||$user->canDo('work')) && $consumptions->isNotEmpty())
<details class="cq-card" @if(old('_operation')==='material-return'||request('returns_page')) open @endif><summary>{{ __('Return unused material') }}</summary>
<x-material-returns :movements="$consumptions"/>
{{ $consumptions->links() }}
</details>
@endif
<details class="cq-card" @if(request('movements_page')) open @endif><summary>{{ __('Stock movement history') }}</summary><form class="cq-page-filter"><x-select label="Stock item" name="item"><option value="">{{ __('All items') }}</option>@foreach($movementItems as $item)<option value="{{ $item->id }}" @selected((string)request('item')===(string)$item->id)>{{ $item->name }}</option>@endforeach</x-select><button class="cq-button">{{ __('Apply filters') }}</button></form><p>{{ __('All movements remain available across pages. Original movements are kept when goods are returned or corrected.') }}</p><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Stock item') }}</th><th>{{ __('Movement') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Time') }}</th></tr></thead><tbody>@foreach($movements as $movement)<tr><td>{{ $movement->name }}</td><td>{{ __($movement->kind) }} · #{{ $movement->id }}@if($movement->origin_id) · {{ __('Original') }} #{{ $movement->origin_id }}@endif</td><td><bdi>{{ $movement->quantity<0?'−':'+' }}{{ $quantity($movement->quantity) }}</bdi> {{ $movement->unit }}</td><td>{{ $movement->reason }}</td><td><bdi>{{ \App\Domain\LocalTime::display($movement->posted_at) }}</bdi></td></tr>@endforeach</tbody></table></div>{{ $movements->links() }}</details>
</div>
<datalist id="stock-unit-options"><option value="{{ __('piece') }}"><option value="{{ __('litre') }}"><option value="{{ __('kilogram') }}"></datalist>
</x-filament-panels::page>
