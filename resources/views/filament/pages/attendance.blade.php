<x-filament-panels::page>
<div class="cq-shell cq-page-attendance">
@if(session('success'))<div class="cq-notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="cq-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="cq-card cq-attendance-status"><h2>{{ __('Attendance') }}</h2><p class="cq-meta">{{ __('Record your arrival from Today. Record departure when you leave.') }}</p>
@if($employee)@if($open)<p class="cq-attendance-since">{{ __('Arrival') }}: {{ \App\Domain\LocalTime::display($open->effective_in) }}</p><x-op action="attendance-out" label="Record departure"/>@else<x-op action="attendance-in" label="Record arrival"/>@endif @endif</div>
<div class="cq-card cq-attendance-history"><h2>{{ __('Attendance history') }}</h2>
@forelse($attendance as $interval)
<details class="cq-detail"><summary>{{ $interval->employee_name }} · {{ \App\Domain\LocalTime::display($interval->effective_in) }} → {{ $interval->effective_out?\App\Domain\LocalTime::display($interval->effective_out):__('Still present') }}</summary>
<p>{{ __('Original arrival') }}: {{ \App\Domain\LocalTime::display($interval->original_in) }} · {{ __('Original departure') }}: {{ \App\Domain\LocalTime::display($interval->original_out) }}</p>
@if($manager)
@php $start=\Carbon\CarbonImmutable::parse($interval->effective_in,'UTC')->setTimezone(\App\Domain\LocalTime::zone()); $end=$interval->effective_out?\Carbon\CarbonImmutable::parse($interval->effective_out,'UTC')->setTimezone(\App\Domain\LocalTime::zone()):null; @endphp
<x-op action="attendance-correct" :id="$interval->id" label="Correct attendance">
<x-field label="Arrival" name="effective_in" type="datetime-local" step="1" :value="$start->format('Y-m-d\TH:i:s')" required/>
<x-field label="Departure" name="effective_out" type="datetime-local" step="1" :value="$end?->format('Y-m-d\TH:i:s')??''"/>
<x-field label="Start UTC offset if ambiguous" name="in_offset" :value="$start->format('P')"/>
<x-field label="End UTC offset if ambiguous" name="out_offset" :value="$end?->format('P')??''"/>
<x-field label="Correction reason" name="reason" required/>
</x-op>@endif</details>
@empty<p class="cq-empty">{{ __('No attendance recorded yet.') }}</p>@endforelse
{{ $attendance->links() }}</div>
<div class="cq-card cq-attendance-logins"><h2>{{ __('System login history') }}</h2><div class="cq-table-wrap"><table class="cq-table"><thead><tr><th>{{ __('Employee') }}</th><th>{{ __('Login time') }}</th></tr></thead><tbody>@foreach($logins as $login)<tr><td>{{ $login->name }}</td><td>{{ \App\Domain\LocalTime::display($login->posted_at) }}</td></tr>@endforeach</tbody></table></div>{{ $logins->links() }}</div>
</div>
</x-filament-panels::page>
