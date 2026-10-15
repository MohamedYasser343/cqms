@if(in_array($line->state,['in_progress','completed']))
<details class="cq-detail" @if(old('_operation')==='materials' && (string)old('_record')===(string)$line->id) open @endif><summary>{{ __('Record service materials') }}</summary>
<p>{{ __('Record only actual use. Waste is separate and cannot be returned.') }}</p>
@if($materials->isEmpty())<p>{{ __('No active service materials. Ask a manager to add materials and receive stock.') }}</p>@else
<x-op action="materials" :id="$line->id" label="Record service materials" :compact="true">
<x-stock-lines :items="$materials" :material="true" :record="$line->id"/>
<x-select label="Usage reason" name="reason"><option value="{{ __('Materials for this service') }}">{{ __('Materials for this service') }}</option><option value="{{ __('Spillage or damage') }}">{{ __('Spillage or damage') }}</option></x-select>
<x-field label="Additional explanation" name="note"/>
</x-op>@endif
</details>
<x-material-returns :movements="$materialReturns->get($line->id,collect())"/>
@endif
