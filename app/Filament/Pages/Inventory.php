<?php

namespace App\Filament\Pages;

use App\Domain\CommerceWorkspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Inventory extends Page
{
    protected string $view = 'filament.pages.inventory';

    protected static ?string $slug = 'inventory';

    protected static ?string $title = 'Stock';

    protected static ?string $navigationLabel = 'Stock';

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
        $user = auth()->user();

        return $user instanceof User && $user->active && ($user->canDo('inventory') || $user->canDo('read') || $user->canDo('product_sales') || $user->canDo('work'));
    }

    protected function getViewData(): array
    {
        return CommerceWorkspace::data(auth()->user(), 'inventory');
    }
}
