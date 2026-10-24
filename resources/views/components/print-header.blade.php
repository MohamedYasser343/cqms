@props(['organization', 'title', 'reference', 'date'])
<header class="print-header">
    <div class="print-brand">
        <img src="{{ asset('cyber-queen-mark.png') }}" alt="" width="60" height="60">
        <h1>{{ $organization }}</h1>
    </div>
    <div class="print-heading">
        <h2>{{ $title }}</h2>
        <p class="print-reference"><strong data-reference><bdi>{{ $reference }}</bdi></strong></p>
        <p class="print-date">@if(preg_match('/^(.*) (\d{2}:\d{2}) ([+-]\d{2}:\d{2})$/u', $date, $dateParts))<bdi>{{ $dateParts[1] }}</bdi> · <bdi dir="ltr">{{ $dateParts[2] }} UTC{{ $dateParts[3] }}</bdi>@else<bdi>{{ $date }}</bdi>@endif</p>
        <p id="reprint" class="print-reprint" hidden>{{ __('Reprint — same reference') }}</p>
    </div>
</header>
