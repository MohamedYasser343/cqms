<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Orders extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'orders';

    protected static ?string $title = 'Service orders';

    protected static ?string $navigationLabel = 'Customers & orders';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?int $navigationSort = 1;

    public function getTitle(): string|Htmlable
    {
        return __(static::$title);
    }

    public static function getNavigationLabel(): string
    {
        return __(static::$navigationLabel);
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->active && (auth()->user()->canDo('orders') || auth()->user()->canDo('read')) ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'orders');
    }
}
