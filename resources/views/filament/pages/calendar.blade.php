<div class="cq-card" id="weekly-planner">
    <div class="cq-section-heading"><div><h3>{{ __('Shift calendar') }}</h3><p class="cq-meta"><bdi>{{ $week }} → {{ $week_end }}</bdi> · {{ $timezone }}</p></div><x-help text="Choose a day to add a shift. Open a shift to change it. Draft shifts are visible only to managers until published."/></div>
    <form class="cq-page-filter" method="get">
        <x-field label="Week beginning" name="week" type="date" :value="$week"/>
        @if($manager)<x-select label="Employee filter" name="employee_filter"><option value="">{{ __('All employees') }}</option>@foreach(\Illuminate\Support\Facades\DB::table('employees')->orderBy('name')->get() as $e)<option value="{{ $e->id }}" @selected($selected_employee===$e->id)>{{ $e->name }}</option>@endforeach</x-select>@endif
        <button class="cq-button" type="submit">{{ __('View week') }}</button>
    </form>
    <nav class="cq-actions cq-week-nav" aria-label="{{ __('Week navigation') }}">
        @foreach(['previous_week'=>'Previous week','next_week'=>'Next week'] as $key=>$label)<a class="cq-button secondary" href="{{ route('filament.admin.pages.schedule',['week'=>$$key,'employee_filter'=>request('employee_filter')]) }}">{{ __($label) }}</a>@endforeach
        <a class="cq-link" href="{{ route('filament.admin.pages.schedule') }}">{{ __('Today') }}</a>
        @if($manager)<a class="cq-link" href="#new-assignment">{{ __('Add assignment') }}</a><a class="cq-link" href="#generate-week">{{ __('Generate a draft week') }}</a>@endif
    </nav>
    <div class="cq-legend"><span class="cq-badge">{{ __('Published') }}</span><span class="cq-badge warning">{{ __('Draft') }}</span><span class="cq-badge canceled">{{ __('Canceled') }}</span></div>
    <div class="cq-calendar" data-calendar>
        <div class="cq-calendar-head"><strong>{{ __('Employee') }}</strong>@foreach($days as $day)<strong class="{{ $day['today']?'cq-today':'' }}">{{ $day['label'] }}<small><bdi>{{ $day['short'] }}</bdi></small></strong>@endforeach</div>
        @forelse($planner_employees as $e)
        <div class="cq-calendar-row" data-employee="{{ $e->id }}"><strong class="cq-employee-label">{{ $e->name }}</strong>
            @foreach($days as $day)
            <section class="cq-day-cell {{ $day['today']?'cq-today':'' }}" aria-label="{{ $e->name }} {{ $day['date'] }}" data-date="{{ $day['date'] }}">
                <h4 class="cq-mobile-day">{{ $day['label'] }} · <bdi>{{ $day['short'] }}</bdi></h4>
                @foreach($schedules->where('employee_id',$e->id) as $shift)
                    @php $segment=\App\Domain\VisualPlanning::segment($shift->starts_at,$shift->ends_at,$day); @endphp
                    @if($segment)
                    <a class="cq-shift {{ $shift->status }}" href="#shift-{{ $shift->id }}" data-shift="{{ $shift->id }}" aria-label="{{ $e->name }} {{ $time($shift->starts_at) }} {{ __($shift->status) }}">
                        <strong><bdi>{{ $segment['start'] }}–{{ $segment['end'] }}</bdi></strong><span>{{ __($shift->status) }}</span>
                        @if($shift->template_name)<small>{{ $shift->template_name }}</small>@endif
                        @if($segment['continues_before']||$segment['continues_after'])<small>{{ __('Continues overnight') }}</small>@endif
                        <small>{{ __('Break minutes') }}: {{ $shift->break_minutes }}</small>
                        <span class="cq-mini-track" aria-hidden="true"><span style="inset-inline-start:{{ $segment['left'] }}%;width:{{ $segment['width'] }}%"></span></span>
                    </a>
                    @endif
                @endforeach
                @if($manager&&$e->active)<button type="button" class="cq-add-shift" data-add-shift data-employee="{{ $e->id }}" data-date="{{ $day['date'] }}">+ {{ __('Add shift') }}</button>@endif
            </section>
            @endforeach
        </div>
        @empty<div class="cq-empty">{{ __('No assignments for this week.') }}</div>@endforelse
    </div>
    @if($schedules->isEmpty())<p class="cq-empty">{{ __('No assignments for this week.') }}</p>@endif
    @if($manager&&$schedules->where('status','draft')->isNotEmpty())<x-op action="publish" label="Publish draft week">@foreach($schedules->where('status','draft') as $shift)<input type="hidden" name="ids[]" value="{{ $shift->id }}" data-review-label="{{ __('Planned shift') }}" data-review-value="{{ $shift->employee_name }} · {{ $time($shift->starts_at) }} → {{ $time($shift->ends_at) }}">@endforeach<p>{{ __('Review the draft blocks above. Publishing makes these assignments visible to their employees.') }}</p><strong>{{ $schedules->where('status','draft')->count() }} {{ __('Draft') }}</strong></x-op>@endif
</div>
