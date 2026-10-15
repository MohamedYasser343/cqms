@props(['title','rows','unit','description'=>null,'signed'=>false,'chartId'])
@php $maximum=max(1,collect($rows)->flatMap(fn($row)=>array_column($row['values'],'amount'))->map(fn($amount)=>abs($amount))->max()??1); @endphp
<section class="cq-card cq-chart-card" id="{{ $chartId }}" data-chart="{{ $chartId }}" aria-label="{{ __($title) }}">
    <div class="cq-section-heading"><h3>{{ __($title) }}</h3>@if($description)<x-help :text="$description"/>@endif</div>
    <p class="cq-meta">{{ __($unit) }} · {{ __($description??'') }}</p>
    @if(empty($rows))<p class="cq-empty">{{ __('No records in this period.') }}</p>@else
    @foreach($rows as $row)
    <div class="cq-chart-row"><strong>{{ $row['label'] }}</strong>
        @foreach($row['values'] as $value)
        <a href="{{ $value['url'] }}" class="cq-chart-bar-link" aria-label="{{ $row['label'] }} · {{ __($value['label']) }}: {{ $value['display'] }}" data-value="{{ $value['amount'] }}">
            <span>{{ __($value['label']) }}</span><span class="cq-bar-track {{ $signed?'signed':'' }}" aria-hidden="true"><span class="cq-bar {{ $value['color']??'teal' }}" style="width:{{ abs($value['amount'])/$maximum*($signed?50:100) }}%;{{ $signed?'left:'.($value['amount']<0?50-abs($value['amount'])/$maximum*50:50).'%':'' }}"></span></span><bdi>{{ $value['display'] }}</bdi>
        </a>
        @endforeach
    </div>
    @endforeach
    @if(collect($rows)->flatMap(fn($row)=>array_column($row['values'],'amount'))->every(fn($amount)=>$amount==0))<p class="cq-meta">{{ __('All values are zero for this period.') }}</p>@endif
    @endif
</section>
