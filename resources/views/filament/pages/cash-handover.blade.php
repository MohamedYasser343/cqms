<div class="cq-page-cash">
@if(session('closed_cash_session'))
<div class="cq-actions"><a class="cq-button" data-closed-cash-print href="{{ url('/print/session/'.session('closed_cash_session')) }}">{{ __('Print reconciliation') }}</a><a class="cq-link" href="{{ \App\Filament\Pages\Overview::getUrl() }}">{{ __('Back to today') }}</a></div>
@endif
@if($current_cash_session)
@php $expectedCash=\App\Domain\Ledger::expected($current_cash_session->id); @endphp
<section class="cq-card cq-cash-current" data-current-cash-session="{{ $current_cash_session->id }}">
    <div class="cq-section-heading"><div><h2>{{ $current_cash_session->drawer_name }}</h2><p class="cq-meta">{{ $current_cash_session->cashier_name }} · <bdi>{{ $current_cash_session->reference }}</bdi> · {{ __('Started') }} {{ $time($current_cash_session->opened_at) }}</p></div><span class="cq-badge">{{ __('Open') }}</span></div>
    <p class="cq-cash-instruction">{{ __('Count the cash physically in the drawer, then enter the amount.') }}</p>
    <div class="cq-cash-count-layout">
        <div class="cq-cash-expected"><span>{{ __('Expected cash') }}</span><strong data-current-cash-expected><bdi>{{ $money($expectedCash) }}</bdi></strong><p>{{ __('Opening cash plus cash added, minus cash taken out.') }}</p></div>
        <x-cash-close :session="$current_cash_session" :expected="$expectedCash" :precision="(int)($settings['precision']??2)" :currency="$settings['currency']??''"/>
    </div>
    @include('filament.pages.cash-session-activity',['cashSession'=>$current_cash_session])
    <details class="cq-detail" @if(old('_operation')==='movement'&&(int)old('_record')===$current_cash_session->id) open @endif><summary>{{ __('Record cash movement') }}</summary>
        <x-op action="movement" :id="$current_cash_session->id" label="Record movement"><x-select label="Movement type" name="kind"><option value="safe_drop">{{ __('Safe drop') }}</option>@if($manager)<option value="paid_in">{{ __('Paid in') }}</option><option value="paid_out">{{ __('Paid out') }}</option>@endif</x-select><x-field label="Movement amount (minor units)" name="amount" type="number" min="1" required/><x-field label="Movement category" name="category" required/><x-field label="Movement reason" name="reason" required/></x-op>
    </details>
</section>
@else
<section class="cq-card cq-cash-opening"><h2>{{ __('You have no open cash drawer.') }}</h2><p class="cq-meta">{{ __('Open a drawer when you start handling cash. Enter only the cash already inside it.') }}</p>
    @if($drawers->whereNotIn('id',$busy_drawer_ids)->isNotEmpty())
        <x-op action="open-session" label="Open cash session"><x-select label="Cash drawer" name="drawer_id" required>@foreach($drawers as $drawer)<option value="{{ $drawer->id }}" @disabled(in_array($drawer->id,$busy_drawer_ids,true))>{{ $drawer->name }}@if(in_array($drawer->id,$busy_drawer_ids,true)) · {{ __('In use') }}@endif</option>@endforeach</x-select><x-field label="Opening float (minor units)" name="opening_float" :money="true" value="0" required/></x-op>
    @else<p class="cq-empty">{{ __('All drawers are currently in use.') }}</p>@endif
</section>
@endif
@if($manager&&$other_open_cash_sessions->isNotEmpty())
<details class="cq-card" @if(old('_operation')==='close-session'&&(!$current_cash_session||(int)old('_record')!==$current_cash_session->id)) open @endif>
    <summary>{{ __('Other open drawers') }} <span class="cq-count">{{ $other_open_cash_sessions->count() }}</span></summary>
    @foreach($other_open_cash_sessions as $cashSession)
    <details class="cq-detail" @if(old('_operation')==='close-session'&&(int)old('_record')===$cashSession->id) open @endif>
        <summary>{{ $cashSession->cashier_name }} · {{ $cashSession->drawer_name }} <bdi>{{ $cashSession->reference }}</bdi></summary>
        @php $otherExpected=\App\Domain\Ledger::expected($cashSession->id); @endphp
        <p class="cq-meta">{{ __('Expected cash') }}: <bdi>{{ $money($otherExpected) }}</bdi> · {{ __('Started') }} {{ $time($cashSession->opened_at) }}</p>
        <p class="cq-cash-forced-note">{{ __('You are closing another employee’s drawer. Count its cash and explain why you are closing it.') }}</p>
        <x-cash-close :session="$cashSession" :expected="$otherExpected" :precision="(int)($settings['precision']??2)" :currency="$settings['currency']??''" :forced="true"/>
        @include('filament.pages.cash-session-activity')
    </details>
    @endforeach
</details>
@endif
<details class="cq-card cq-cash-history" @if(request('cash_history_page')||old('_operation')==='review-session') open @endif>
    <summary>{{ __('Past handovers') }} <span class="cq-count">{{ $closed_cash_sessions->total() }}</span></summary>
    @forelse($closed_cash_sessions as $cashSession)
    <details class="cq-detail" @if(old('_operation')==='review-session'&&(int)old('_record')===$cashSession->id) open @endif>
        <summary><span>{{ $cashSession->drawer_name }} · {{ $cashSession->cashier_name }}</span> <bdi>{{ $cashSession->reference }}</bdi> <span class="cq-meta">{{ $time($cashSession->closed_at) }}</span></summary>
        <div class="cq-cash-breakdown">@foreach(['expected'=>'Expected cash','counted'=>'Counted cash','variance'=>'Variance'] as $key=>$label)<div><span>{{ __($label) }}</span><strong><bdi>{{ $money($cashSession->$key) }}</bdi></strong></div>@endforeach</div>
        @if($cashSession->reason)<p class="cq-meta">{{ $cashSession->reason }}</p>@endif
        @if($cashSession->forced)<p class="cq-meta">{{ __('Manager forced closure') }}</p>@endif
        @include('filament.pages.cash-session-activity')
        @if($manager&&!\Illuminate\Support\Facades\DB::table('cash_reviews')->where('session_id',$cashSession->id)->exists())<x-op action="review-session" :id="$cashSession->id" label="Record variance review"><x-field label="Review comment" name="reason" required/></x-op>@endif
        <a class="cq-link" href="{{ url('/print/session/'.$cashSession->id) }}">{{ __('Print reconciliation') }}</a>
    </details>
    @empty<p class="cq-empty">{{ __('No past handovers yet.') }}</p>@endforelse
    {{ $closed_cash_sessions->links() }}
</details>
</div>
