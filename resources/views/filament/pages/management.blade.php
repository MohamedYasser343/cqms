<x-filament-panels::page>
<div class="cq-shell cq-page-management"><div class="cq-management-grid">
@if($pendingReviews>0)
<a class="cq-task-action" href="{{ \App\Filament\Pages\Approvals::getUrl() }}" data-pending-reviews="{{ $pendingReviews }}"><span class="cq-task-icon" aria-hidden="true">@svg('heroicon-o-check-circle', 'fi-icon')</span><span class="cq-task-copy"><strong>{{ __('Requests needing review') }} · {{ $pendingReviews }}</strong><span>{{ __('Review requests and choose the next action.') }}</span></span></a>
@endif
@foreach([
    \App\Filament\Pages\ServiceCatalog::class=>['Services and prices','Keep your services and prices up to date.','heroicon-o-sparkles'],
    \App\Filament\Pages\CashSessions::class=>['Cash drawers','Check your drawer and hand over cash.','heroicon-o-banknotes'],
    \App\Filament\Pages\Administration::class=>['Accounts and settings','Manage staff access and business settings.','heroicon-o-cog-6-tooth'],
    \App\Filament\Pages\AuditTrail::class=>['Audit trail','Find who changed a record and when.','heroicon-o-shield-check'],
] as $page=>[$label,$description,$icon])
@if($page::canAccess())<a class="cq-task-action" href="{{ $page::getUrl() }}"><span class="cq-task-icon" aria-hidden="true">@svg($icon, 'fi-icon')</span><span class="cq-task-copy"><strong>{{ __($label) }}</strong><span>{{ __($description) }}</span></span></a>@endif
@endforeach
</div></div>
</x-filament-panels::page>
