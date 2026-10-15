@php
    $period=['from'=>$filters['from'],'to'=>$filters['to']];
    $reportUrl=fn($extra=[],$anchor='')=>route('filament.admin.pages.reports',array_merge($period,$extra)).($anchor?'#'.$anchor:'');
    $series=array_values($charts['series']);
    $min=min(0,collect($series)->min('net')??0);
    $max=max(1,collect($series)->max('gross')??0,collect($series)->max('refunds')??0);
    $y=fn($value)=>175-($value-$min)/($max-$min)*150;
    $x=fn($index)=>80+$index/max(1,count($series)-1)*660;
@endphp
<div class="cq-next"><strong>{{ __('Understand your reports') }}</strong><p>{{ __('Choose a period, compare the charts, then select a value to open its records. Service value, money received and cash in the drawer are different figures.') }}</p><p>{{ $filters['from'] }} → {{ $filters['to'] }} · {{ $settings['timezone']??'Africa/Cairo' }}</p></div>
<section class="cq-card cq-chart-card" id="collection-trend" data-chart="collection-trend" aria-label="{{ __('Collection trend') }}">
    <div class="cq-section-heading"><h3>{{ __('Collection trend') }}</h3><x-help text="Gross receipts minus actual refunds equals net collections. Opening cash and drawer transfers are excluded. Select a period to view its receipt records."/></div>
    <p class="cq-meta">{{ __('Posting dates') }} · {{ __($settings['currency']) }} · {{ __(['day'=>'Daily totals','week'=>'Weekly totals','month'=>'Monthly totals'][$charts['bucket']]) }}</p>
    <div class="cq-legend"><span class="cq-badge">{{ __('Gross collections') }}</span><span class="cq-badge refund">{{ __('Actual refunds') }}</span><span class="cq-badge net">{{ __('Net collections') }}</span></div>
    <svg viewBox="0 0 800 215" class="cq-line-chart" role="group" aria-label="{{ __('Collection trend') }}"><title>{{ __('Collection trend') }} · {{ $filters['from'] }} → {{ $filters['to'] }}</title>
        @foreach([0,.5,1] as $tick)@php $amount=$min+($max-$min)*$tick; @endphp<line x1="80" x2="740" y1="{{ $y($amount) }}" y2="{{ $y($amount) }}" stroke="#d7e3dd"/><text x="75" y="{{ $y($amount)+4 }}" text-anchor="end">{{ number_format($amount/(10**(int)$settings['precision']),0) }}</text>@endforeach
        @foreach(['gross'=>'#087d73','refunds'=>'#b3652c','net'=>'#4267b2'] as $metric=>$color)
        <polyline points="{{ implode(' ',array_map(fn($point,$index)=>$x($index).','.$y($point[$metric]),$series,array_keys($series))) }}" fill="none" stroke="{{ $color }}" stroke-width="3"/>
        @foreach($series as $index=>$point)<a href="{{ $reportUrl(['from'=>$point['from'],'to'=>$point['to']],'collections-records') }}" tabindex="0" aria-label="{{ $point['from'] }} · {{ __(['gross'=>'Gross collections','refunds'=>'Actual refunds','net'=>'Net collections'][$metric]) }}: {{ $money($point[$metric]) }}"><circle cx="{{ $x($index) }}" cy="{{ $y($point[$metric]) }}" r="4" fill="{{ $color }}"/><title>{{ $point['from'] }} · {{ $money($point[$metric]) }}</title></a>@endforeach
        @endforeach
        <text x="80" y="205">{{ $filters['from'] }}</text><text x="740" y="205" text-anchor="end">{{ $filters['to'] }}</text>
    </svg>
    <details class="cq-chart-data"><summary>{{ __('Chart values and records') }}</summary><table class="cq-table"><thead><tr><th>{{ __('Period') }}</th><th>{{ __('Gross') }}</th><th>{{ __('Refunds') }}</th><th>{{ __('Net') }}</th></tr></thead><tbody>@foreach($series as $point)<tr><td><a class="cq-link" href="{{ $reportUrl(['from'=>$point['from'],'to'=>$point['to']],'collections-records') }}">{{ $point['from'] }} → {{ $point['to'] }}</a></td>@foreach(['gross','refunds','net'] as $metric)<td data-series="{{ $metric }}" data-value="{{ $point[$metric] }}">{{ $money($point[$metric]) }}</td>@endforeach</tr>@endforeach</tbody></table></details>
    @if($report['gross']===0&&$report['refunds']===0)<p class="cq-empty">{{ __('No collections or refunds in this period.') }}</p>@endif
</section>
@php
    $deliveryRows=[];$paymentRows=[];
    foreach($charts['delivery'] as $state=>$count){$deliveryRows[]=['label'=>__($state),'values'=>[['label'=>'Orders','amount'=>$count,'display'=>(string)$count,'url'=>$reportUrl(['delivery_state'=>$state],'report-orders')]]];}
    foreach($charts['payment'] as $state=>$count){$paymentRows[]=['label'=>__($state),'values'=>[['label'=>'Orders','amount'=>$count,'display'=>(string)$count,'url'=>$reportUrl(['payment_state'=>$state],'report-orders'),'color'=>'blue']]];}
    $deliveryValues=collect($breakdowns['delivery'])->groupBy('service')->map(fn($records,$name)=>['label'=>$name,'values'=>[['label'=>'Delivered service value','amount'=>$records->sum('value'),'display'=>$money($records->sum('value')),'url'=>$reportUrl([],'service-'.substr(hash('sha256',$name),0,12))]]])->values()->all();
    $attendanceRows=$employeeHours->map(fn($row)=>['label'=>$row['employee']->name,'values'=>array_map(fn($key,$label)=>['label'=>$label,'amount'=>$row['hours'][$key]/60,'display'=>number_format($row['hours'][$key]/60,2).' '.__('hours'),'url'=>$reportUrl([],'hours-'.$row['employee']->id),'color'=>$key==='planned'?'teal':'blue'],['planned','actual'],['Planned hours','Closed actual hours'])])->all();
    $varianceRows=$breakdowns['cash']->whereNotNull('closed_at')->map(fn($s)=>['label'=>$s->reference.' · '.$s->cashier.($s->forced?' · '.__('Forced closure'):''),'values'=>[['label'=>'Variance','amount'=>$s->variance,'display'=>$money($s->variance),'url'=>$reportUrl([],'session-'.$s->id),'color'=>$s->variance<0?'orange':'teal']]])->values()->all();
@endphp
<div class="cq-grid cq-chart-grid"><x-bar-chart title="Work status" chart-id="delivery-states" :rows="$deliveryRows" unit="Order count" description="Issued orders through the report cutoff. Delivery and payment states are shown separately."/><x-bar-chart title="Payment status" chart-id="payment-states" :rows="$paymentRows" unit="Order count" description="Issued orders through the report cutoff. Delivery and payment states are shown separately."/></div>
<div class="cq-grid">@foreach(['due'=>'Balance due','refund_due'=>'Refunds due','completed_unpaid'=>'Completed but unpaid orders'] as $key=>$label)<div class="cq-metric"><span>{{ __($label) }}</span><strong data-chart-balance="{{ $key }}" data-value="{{ $charts['balances'][$key] }}">{{ $key==='completed_unpaid'?$charts['balances'][$key]:$money($charts['balances'][$key]) }}</strong></div>@endforeach</div>
<x-bar-chart title="Delivered service value by service" chart-id="delivery-value" :rows="$deliveryValues" :unit="$settings['currency']" description="Completion dates and credits through the cutoff. This is service value, not money received."/>
<x-bar-chart title="Planned versus actual hours" chart-id="attendance-hours" :rows="$attendanceRows" unit="hours" description="Whole intervals by local start date; open intervals are provisional. Planned breaks are not deducted from actual hours."/>
<x-bar-chart title="Cash variance by session" chart-id="cash-variance" :rows="$varianceRows" :unit="$settings['currency']" :signed="true" description="Session opening dates. Variance is counted cash minus expected cash. Only closed sessions have a final variance."/>
