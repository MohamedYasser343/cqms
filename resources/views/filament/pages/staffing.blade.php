<div class="cq-hero"><div><h2>{{ __('Weekly schedule') }}</h2><p>{{ $manager?__('Choose an employee and shift times, then save. Employees see their shifts immediately.'):__('Your shifts for the week.') }}</p></div></div>
@include('filament.pages.calendar')
@if($manager)
<div class="cq-card" id="new-assignment"><h3>{{ __('Add shift') }}</h3>
<x-op action="schedule" label="Add assignment">
    <x-select label="Employee" name="employee_id" required>@foreach($employees as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</x-select>
    <x-field label="Schedule start" name="starts_at" type="datetime-local" required/>
    <x-field label="Schedule end" name="ends_at" type="datetime-local" required/>
    <details class="cq-advanced"><summary>{{ __('Advanced time options') }}</summary><p>{{ __('Only choose an offset when the clock changes and a local time occurs twice.') }}</p>
        <x-select label="Start UTC offset if ambiguous" name="start_offset"><option value="">{{ __('Automatic') }}</option><option value="+02:00">UTC +02:00</option><option value="+03:00">UTC +03:00</option></x-select>
        <x-select label="End UTC offset if ambiguous" name="end_offset"><option value="">{{ __('Automatic') }}</option><option value="+02:00">UTC +02:00</option><option value="+03:00">UTC +03:00</option></x-select>
    </details>
</x-op></div>
@endif
@if($schedules->isNotEmpty())
<div class="cq-card"><h3>{{ __('Shift details') }}</h3>
@foreach($schedules as $shift)
@php
    $localStart=\Carbon\CarbonImmutable::parse($shift->starts_at,'UTC')->setTimezone(\App\Domain\LocalTime::zone());
    $localEnd=\Carbon\CarbonImmutable::parse($shift->ends_at,'UTC')->setTimezone(\App\Domain\LocalTime::zone());
@endphp
<details class="cq-detail" id="shift-{{ $shift->id }}"><summary>{{ $shift->employee_name }} · {{ $time($shift->starts_at) }} → {{ $time($shift->ends_at) }} @if($shift->status==='canceled') · {{ __('Canceled') }} @endif</summary>
@if($manager)
<x-op action="schedule" :id="$shift->id" :label="$shift->status==='canceled'?'Restore shift':'Save shift'">
    <input type="hidden" name="employee_id" value="{{ $shift->employee_id }}"/>
    <x-field label="Schedule start" name="starts_at" type="datetime-local" :value="$localStart->format('Y-m-d\TH:i')" required/>
    <x-field label="Schedule end" name="ends_at" type="datetime-local" :value="$localEnd->format('Y-m-d\TH:i')" required/>
    <details class="cq-advanced"><summary>{{ __('Advanced time options') }}</summary>
        <x-select label="Start UTC offset if ambiguous" name="start_offset"><option value="">{{ __('Automatic') }}</option><option value="+02:00">UTC +02:00</option><option value="+03:00">UTC +03:00</option></x-select>
        <x-select label="End UTC offset if ambiguous" name="end_offset"><option value="">{{ __('Automatic') }}</option><option value="+02:00">UTC +02:00</option><option value="+03:00">UTC +03:00</option></x-select>
    </details>
</x-op>
@if($shift->status!=='canceled')<x-op action="cancel-schedule" :id="$shift->id" label="Cancel shift"/>@endif
@endif
</details>
@endforeach
</div>
@endif
