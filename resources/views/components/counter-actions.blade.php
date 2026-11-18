@props(['menu' => false])

@php
    $user = auth()->user();
    $actions = [
        'orders' => [\App\Filament\Pages\Orders::class, 'New service order', 'Choose services, assign work and take payment.', 'heroicon-o-document-plus'],
        'product_sales' => [\App\Filament\Pages\ProductSales::class, 'Sell products', 'Choose products and take payment.', 'heroicon-o-shopping-bag'],
        'purchasing' => [\App\Filament\Pages\Purchasing::class, 'Record a purchase', 'Add goods and record what you paid.', 'heroicon-o-cube'],
    ];
    $actions = array_filter($actions, fn ($permission) => $user?->canDo($permission), ARRAY_FILTER_USE_KEY);
@endphp

@if ($actions && $menu)
    <x-filament::dropdown class="cq-counter-menu" :shift="true" width="xs">
        <x-slot name="trigger">
            <button type="button" class="cq-button cq-counter-trigger">
                @svg('heroicon-o-plus', 'fi-icon', ['aria-hidden' => 'true'])
                <span>{{ __('New transaction') }}</span>
            </button>
        </x-slot>
        <x-filament::dropdown.list>
            @foreach ($actions as [$page, $label, $description, $icon])
                <x-filament::dropdown.list.item tag="a" :href="$page::getUrl()" :icon="$icon">
                    {{ __($label) }}
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@elseif ($actions)
    <section class="cq-counter-tasks" aria-labelledby="cq-counter-tasks-title">
        <h2 id="cq-counter-tasks-title">{{ __('Start a transaction') }}</h2>
        <div class="cq-daily-shortcuts">
            @foreach ($actions as $permission => [$page, $label, $description, $icon])
                <a class="cq-task-action" data-task="{{ $permission }}" href="{{ $page::getUrl() }}">
                    <span class="cq-task-icon" aria-hidden="true">@svg($icon, 'fi-icon')</span>
                    <span class="cq-task-copy">
                        <strong>{{ __($label) }}</strong>
                        <span>{{ __($description) }}</span>
                    </span>
                    @svg('heroicon-o-chevron-right', 'cq-task-chevron', ['aria-hidden' => 'true'])
                </a>
            @endforeach
        </div>
    </section>
@endif
