<?php

namespace App\Filament\Pages;

use App\Domain\CustomerWorkspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Customers extends Page
{
    protected string $view = 'filament.pages.customers';

    protected static ?string $slug = 'customers';

    protected static ?string $title = 'Customers';

    protected static ?string $navigationLabel = 'Customers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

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
        return auth()->user()?->active && auth()->user()->canDo('customers') ?? false;
    }

    protected function getViewData(): array
    {
        return CustomerWorkspace::data(auth()->user());
    }
}
