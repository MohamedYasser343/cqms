<?php

namespace App\Filament\Pages;

use App\Domain\CommerceWorkspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ProductSales extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.product-sales';

    protected static ?string $slug = 'product-sales';

    protected static ?string $title = 'Sell products';

    protected static ?string $navigationLabel = 'Product sales';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 5;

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

        return $user instanceof User && $user->active && ($user->canDo('product_sales') || $user->canDo('read'));
    }

    protected function getViewData(): array
    {
        return CommerceWorkspace::data(auth()->user(), 'product-sales');
    }
}
