<x-filament-panels::page>
<div class="cq-shell"><div class="cq-task-actions">
@if($pendingReviews>0)
<a class="cq-task-action" href="{{ \App\Filament\Pages\Approvals::getUrl() }}" data-pending-reviews="{{ $pendingReviews }}"><strong>{{ __('Requests needing review') }} · {{ $pendingReviews }}</strong></a>
@endif
@foreach([\App\Filament\Pages\ServiceCatalog::class=>'Services and prices',\App\Filament\Pages\CashSessions::class=>'Cash drawers',\App\Filament\Pages\Administration::class=>'Accounts and settings',\App\Filament\Pages\AuditTrail::class=>'Audit trail'] as $page=>$label)
@if($page::canAccess())<a class="cq-task-action" href="{{ $page::getUrl() }}"><strong>{{ __($label) }}</strong></a>@endif
@endforeach
</div></div>
</x-filament-panels::page>
