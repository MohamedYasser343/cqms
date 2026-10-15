<div class="cq-card" id="attendance-timeline" data-attendance-timeline>
    <div class="cq-section-heading"><div><h3>{{ __('Planned and actual timeline') }}</h3><p class="cq-meta">{{ $week }} → {{ $week_end }} · {{ $timezone }}</p></div><x-help text="Planned shifts and actual attendance are separate. Open time is provisional. Corrections preserve the original clock events. These figures do not calculate pay."/></div>
    @if($section!=='schedule')<form class="cq-page-filter"><x-field label="Week beginning" name="week" type="date" :value="$week"/>@if($manager&&$section==='review')<x-select label="Employee filter" name="employee_filter"><option value="">{{ __('All employees') }}</option>@foreach($employees as $e)<option value="{{ $e->id }}" @selected($selected_employee===$e->id)>{{ $e->name }}</option>@endforeach</x-select>@endif<button class="cq-button">{{ __('View week') }}</button></form>@endif
    <p>{{ __('Whole intervals by local start date; open intervals are provisional. Planned breaks are not deducted from actual hours.') }}</p>
    <div class="cq-legend"><span class="cq-badge">{{ __('Planned shift') }}</span><span class="cq-badge actual">{{ __('Actual work') }}</span><span class="cq-badge warning">{{ __('Provisional') }}</span></div>
    @php $visibleTimelineEmployees=$section==='attendance'?$planner_employees:$planner_employees->filter(fn($person)=>$schedules->where('employee_id',$person->id)->where('status','published')->isNotEmpty()||$timeline->where('employee_id',$person->id)->isNotEmpty()); @endphp
    @if($visibleTimelineEmployees->isEmpty())<p class="cq-empty">{{ __('No attendance intervals recorded yet.') }}</p>@endif
    @foreach($visibleTimelineEmployees as $e)
    @php $hours=$hour_totals[$e->id]; @endphp
    <section class="cq-attendance-person" data-timeline-employee="{{ $e->id }}"><h4>{{ $e->name }}</h4>
        <div class="cq-guide">@foreach(['planned'=>'Planned minutes','actual'=>'Actual minutes','outside'=>'Outside schedule','difference'=>'Net difference','open'=>'Open intervals'] as $key=>$label)<span>{{ __($label) }}: <bdi data-hours="{{ $key }}">{{ round($hours[$key],2) }}</bdi></span>@endforeach</div>
        <div class="cq-legend"><strong>{{ __('Week exceptions') }}</strong>@foreach(['early'=>'Early arrival','late_arrival'=>'Late arrival','late_finish'=>'Late finish','unscheduled'=>'Unscheduled minutes'] as $key=>$label)@if($hours[$key]>0)<span class="cq-badge warning">{{ __($label) }}: {{ round($hours[$key],2) }}</span>@endif @endforeach</div>
        @foreach($days as $day)
        <div class="cq-timeline-day"><strong>{{ $day['label'] }} <bdi>{{ $day['short'] }}</bdi></strong><div class="cq-timeline-tracks">
            @foreach(['planned','actual'] as $track)
            <div class="cq-time-row"><span>{{ __($track==='planned'?'Planned shift':'Actual work') }}</span><div class="cq-time-rail" dir="ltr">
                @foreach(($track==='planned'?$schedules->where('status','published'):$timeline)->where('employee_id',$e->id) as $interval)
                @php $segment=\App\Domain\VisualPlanning::segment($track==='planned'?$interval->starts_at:$interval->effective_in,$track==='planned'?$interval->ends_at:$interval->effective_out,$day); @endphp
                @if($segment)<a class="cq-time-block {{ $track }} {{ $track==='actual'&&!$interval->effective_out?'provisional':'' }}" style="left:{{ $segment['left'] }}%;width:{{ $segment['width'] }}%" href="{{ $track==='planned'&&$section!=='schedule'?route('filament.admin.pages.schedule',['week'=>$week,'employee_filter'=>$e->id]).'#shift-'.$interval->id:'#'.($track==='planned'?'shift-'.$interval->id:'interval-'.$interval->id) }}" aria-label="{{ __($track==='planned'?'Planned shift':'Actual work') }} {{ $time($track==='planned'?$interval->starts_at:$interval->effective_in) }} → {{ $time($track==='planned'?$interval->ends_at:$interval->effective_out) }}"></a>@endif
                @endforeach
            </div></div>
            @endforeach
            <div class="cq-time-axis" dir="ltr">@foreach($day['ticks'] as $tick)<span>{{ $tick }}</span>@endforeach</div>
        </div></div>
        @endforeach
        <div class="cq-timeline-records">
        @foreach($schedules->where('employee_id',$e->id)->where('status','published') as $shift)<p><a class="cq-link" href="{{ $section==='schedule'?'#shift-'.$shift->id:route('filament.admin.pages.schedule',['week'=>$week,'employee_filter'=>$e->id]).'#shift-'.$shift->id }}">{{ __('Planned shift') }}: <bdi>{{ $time($shift->starts_at) }} → {{ $time($shift->ends_at) }}</bdi></a></p>@endforeach
        @forelse($timeline->where('employee_id',$e->id) as $interval)
            <div id="interval-{{ $interval->id }}" class="cq-detail" tabindex="-1"><strong>{{ __('Actual work') }}: <bdi>{{ $time($interval->effective_in) }} → {{ $time($interval->effective_out) }}</bdi></strong>
                @if(!$interval->effective_out)<span class="cq-badge warning">{{ __('Provisional') }}</span>@endif
                @if($interval->corrected)<span class="cq-badge">{{ __('Corrected') }}</span>@endif
                @if(json_decode($interval->flags,true))<p class="cq-meta">{{ __('Original clock notes') }}: @foreach(json_decode($interval->flags,true) as $flag)<span class="cq-badge warning">{{ __($flag) }}</span>@endforeach</p>@endif
                <p class="cq-meta">{{ __('Original') }}: {{ $time($interval->original_in) }} → {{ $time($interval->original_out) }}</p>

                @if($section==='attendance')<a class="cq-link" href="#history-{{ $interval->id }}">{{ __('Request attendance correction') }}</a>@elseif($manager)<a class="cq-link" href="{{ route('filament.admin.pages.review',['week'=>$week,'employee_filter'=>$e->id]) }}#correction-requests">{{ __('Attendance review') }}</a>@endif
            </div>
        @empty<p class="cq-meta">{{ __('No attendance intervals recorded yet.') }}</p>@endforelse
        </div>
    </section>
    @endforeach
</div>
