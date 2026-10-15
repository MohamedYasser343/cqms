<?php

namespace App\Filament\Pages;

use App\Domain\CommerceWorkspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Inventory extends Page
{
    protected string $view = 'filament.pages.inventory';

    protected static ?string $slug = 'inventory';

    protected static ?string $title = 'Inventory';

    protected static ?string $navigationLabel = 'Inventory';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 3;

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
        return (bool) (auth()->user()?->active && (auth()->user()?->canDo('inventory') || auth()->user()?->canDo('read') || auth()->user()?->canDo('product_sales') || auth()->user()?->canDo('work')));
    }

    protected function getViewData(): array
    {
        return CommerceWorkspace::data(auth()->user(), 'inventory');
    }
}
