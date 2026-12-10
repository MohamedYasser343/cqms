<section class="cq-audit cq-page-audit" aria-labelledby="cq-audit-intro">
<div class="cq-card cq-audit-filters">
<h2 id="cq-audit-intro">{{ __('See what happened, without the technical details.') }}</h2>
<p>{{ __('Who made the change, when it happened and what changed. Newest activity comes first.') }}</p>
@if($auditFilterError)<div class="cq-errors" role="alert">{{ $auditFilterError }}</div>@endif
<form class="cq-page-filter" method="get" action="{{ \App\Filament\Pages\AuditTrail::getUrl() }}">
<x-field label="Search activity" name="search" :value="is_string(request('search'))?request('search'):''" :placeholder="__('Name, service, order number or reason')"/>
<x-select label="Activity type" name="activity"><option value="">{{ __('All activity') }}</option><option value="assignments" @selected(request('activity')==='assignments')>{{ __('Service employee changes') }}</option></x-select>
<x-field label="From date" name="from" type="date" :value="is_string(request('from'))?request('from'):''"/>
<x-field label="To date" name="to" type="date" :value="is_string(request('to'))?request('to'):''"/>
<button class="cq-button" type="submit">{{ __('Search') }}</button>
@if(request('search')||request('activity')||request('from')||request('to'))<a class="cq-link" href="{{ \App\Filament\Pages\AuditTrail::getUrl() }}">{{ __('Clear filters') }}</a>@endif
</form>
</div>
<div class="cq-audit-count" role="status">{{ __(':count activities found', ['count'=>$events->total()]) }}</div>
<div class="cq-audit-list">
@forelse($events as $event)
<article class="cq-card cq-audit-event" data-audit-event="{{ $event['id'] }}">
<div class="cq-audit-event-heading"><div><span class="cq-audit-kind">{{ $event['assignment']?__('Service employee changes'):__('Activity') }}</span><h3>{{ $event['title'] }}</h3></div><span class="cq-audit-time">{{ $event['time'] }}</span></div>
<p class="cq-audit-record"><strong>{{ $event['record'] }}</strong>@if($event['reference'])<bdi>{{ $event['reference'] }}</bdi>@endif @if($event['customer'])<span>{{ __('Customer') }}: {{ $event['customer'] }}</span>@endif</p>
<p class="cq-audit-actor">{{ __('Changed by') }}: <strong>{{ $event['actor'] }}</strong></p>
@if($event['assignment'])
<div class="cq-audit-assignment"><div><span>{{ __('Previously assigned to') }}</span><strong>{{ $event['previous_employee'] }}</strong></div><div><span>{{ __('Now assigned to') }}</span><strong>{{ $event['next_employee'] }}</strong></div></div>
@endif
@if($event['reason']||$event['assignment'])<p class="cq-audit-reason"><strong>{{ __('Reason') }}:</strong> {{ $event['reason']?:__('No reason was entered') }}</p>@endif
<details class="cq-detail cq-audit-details"><summary>{{ __('View activity details') }}</summary>
@if($event['changes'])<dl class="cq-audit-changes">@foreach($event['changes'] as $change)<div><dt>{{ $change['label'] }}</dt><dd>@if($change['before']!==null)<span>{{ __('Before') }}: {{ $change['before'] }}</span>@endif<span><strong>{{ $change['before']!==null?__('After'):__('Recorded value') }}:</strong> {{ $change['after'] }}</span></dd></div>@endforeach</dl>
@elseif(!$event['assignment'])<p>{{ __('No extra details were recorded.') }}</p>@endif
@if($event['legacy_assignment'])<p class="cq-audit-legacy">{{ __('This older entry did not save employee names. Names shown are from the employee records available now.') }}</p>@endif
<p class="cq-audit-number">{{ __('Activity number') }}: <bdi>#{{ $event['id'] }}</bdi></p>
</details>
</article>
@empty<div class="cq-card cq-empty">{{ __('No activity matches these filters. Try changing your search.') }}</div>@endforelse
</div>
@if($events->hasPages())
<nav class="cq-audit-pagination" aria-label="{{ __('Activity pages') }}">
@if($events->onFirstPage())<span aria-disabled="true">{{ __('Previous page') }}</span>@else<a class="cq-button secondary" href="{{ $events->previousPageUrl() }}" rel="prev">{{ __('Previous page') }}</a>@endif
<span>{{ __('Page :page of :total',['page'=>$events->currentPage(),'total'=>$events->lastPage()]) }}</span>
@if($events->hasMorePages())<a class="cq-button secondary" href="{{ $events->nextPageUrl() }}" rel="next">{{ __('Next page') }}</a>@else<span aria-disabled="true">{{ __('Next page') }}</span>@endif
</nav>
@endif
</section>
