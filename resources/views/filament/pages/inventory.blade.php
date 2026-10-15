<x-filament-panels::page>
<div class="cq-shell">
@include('filament.pages.commerce-header')
<div class="cq-hero"><div><h2>{{ __('Know what is available before you sell or use it.') }}</h2><p>{{ __('Receive purchases, record sales and record materials actually used. Every change keeps its history.') }}</p></div></div>
<div class="cq-card"><form class="cq-page-filter"><x-field label="Find item by name or code" name="q" :value="request('q','')"/><button class="cq-button">{{ __('Search') }}</button></form></div>
@if($items->isEmpty())<div class="cq-notice">{{ __('No stock items yet. Start by adding a product or service material.') }}</div>@endif
@if($user->canDo('inventory'))
<details class="cq-card" @if(old('_operation')==='stock-item') open @endif><summary>{{ __('Add a product or material') }}</summary>
<x-op action="stock-item" label="Add item" :compact="true"><x-field label="Item code" name="code" required/><x-field label="Item name" name="name" required/><x-select label="Item type" name="kind"><option value="retail">{{ __('Retail product') }}</option><option value="material">{{ __('Service material') }}</option><option value="both">{{ __('Product and material') }}</option></x-select><x-field label="Stock unit" name="unit" list="stock-unit-options" required help="Use one unit for all receipts and uses, such as piece, litre or kilogram. Create a separate item for each variant."/><x-field label="Selling price" name="price" :money="true" value="0" required/><input type="hidden" name="active" value="1"></x-op></details>
@endif
<div class="cq-card"><h3>{{ __('Available stock') }}</h3><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Stock item') }}</th><th>{{ __('Item type') }}</th><th>{{ __('Available stock') }}</th>@if($user->canDo('inventory')||$user->canDo('read'))<th>{{ __('Stock value') }}</th>@endif</tr></thead><tbody>@forelse($items as $item)<tr><td><a href="#item-{{ $item->id }}">{{ $item->name }}</a> · <bdi>{{ $item->code }}</bdi>@unless($item->active) · {{ __('Inactive') }}@endunless</td><td>{{ __(['retail'=>'Retail product','material'=>'Service material','both'=>'Product and material'][$item->kind]) }}</td><td><bdi>{{ $quantity($item->quantity) }}</bdi> {{ $item->unit }}</td>@if($user->canDo('inventory')||$user->canDo('read'))<td><bdi>{{ $money($item->stock_value) }}</bdi></td>@endif</tr>@empty<tr><td>{{ __('No records yet.') }}</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</div>
@if($user->canDo('inventory')||$user->canDo('work'))<div class="cq-card"><h3>{{ __('Find a service for material use') }}</h3><form class="cq-page-filter"><input type="hidden" name="q" value="{{ request('q','') }}"><x-field label="Order reference or service name" name="service_search" :value="request('service_search','')"/><button class="cq-button">{{ __('Search') }}</button></form><p>{{ __('Eligible services are shown in pages. Search or change page to find older work.') }} {{ __('Records') }}: {{ $serviceLines->total() }}</p>{{ $serviceLines->links() }}</div>@endif
@foreach($items as $item)
@if($user->canDo('inventory') || ($user->canDo('work') && in_array($item->kind,['material','both']) && $item->active))
<details class="cq-card" id="item-{{ $item->id }}" @if((string)old('_record')===(string)$item->id && in_array(old('_operation'),['stock-count','stock-adjust','stock-item','material-consume'])) open @endif><summary>{{ $item->name }} · {{ $quantity($item->quantity) }} {{ $item->unit }}</summary>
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
@if(in_array($item->kind,['material','both']) && $item->active)
<h3>{{ __('Record service materials') }}</h3><p>{{ __('Choose the service you worked on. Record used material and waste separately; return unused material from its original movement.') }}</p>
@if($serviceLines->isEmpty())<p>{{ __('No eligible started services. Start an assigned service first.') }}</p>@else
<x-op action="material-consume" :id="$item->id" label="Record material use"><x-select label="Service performed" name="line_id" required><option value="">{{ __('Choose a service') }}</option>@foreach($serviceLines as $line)<option value="{{ $line->id }}">{{ $line->reference }} · {{ $line->name }}</option>@endforeach</x-select><x-select label="Usage type" name="kind"><option value="consumption">{{ __('Used in service') }}</option><option value="waste">{{ __('Waste') }}</option></x-select><x-field label="Quantity used" name="quantity" inputmode="decimal" required/><x-field label="Usage reason" name="reason" required/></x-op>@endif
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
<details class="cq-card" @if(request('movements_page') || request('item')) open @endif><summary>{{ __('Stock movement history') }}</summary><form class="cq-page-filter"><x-select label="Stock item" name="item"><option value="">{{ __('All items') }}</option>@foreach($movementItems as $item)<option value="{{ $item->id }}" @selected((string)request('item')===(string)$item->id)>{{ $item->name }}</option>@endforeach</x-select><button class="cq-button">{{ __('Apply filters') }}</button></form><p>{{ __('All movements remain available across pages. Original movements are kept when goods are returned or corrected.') }}</p><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Stock item') }}</th><th>{{ __('Movement') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Time') }}</th></tr></thead><tbody>@foreach($movements as $movement)<tr><td>{{ $movement->name }}</td><td>{{ __($movement->kind) }} · #{{ $movement->id }}@if($movement->origin_id) · {{ __('Original') }} #{{ $movement->origin_id }}@endif</td><td><bdi>{{ $movement->quantity<0?'−':'+' }}{{ $quantity($movement->quantity) }}</bdi> {{ $movement->unit }}</td><td>{{ $movement->reason }}</td><td><bdi>{{ \App\Domain\LocalTime::display($movement->posted_at) }}</bdi></td></tr>@endforeach</tbody></table></div>{{ $movements->links() }}</details>
</div>
<datalist id="stock-unit-options"><option value="{{ __('piece') }}"><option value="{{ __('litre') }}"><option value="{{ __('kilogram') }}"></datalist>
</x-filament-panels::page>
