<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class CashSessions extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'cash';

    protected static ?string $title = 'Cash handover';

    protected static ?string $navigationLabel = 'Cash sessions';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 4;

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
        return auth()->user()?->active && auth()->user()->canDo('cash') ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'cash');
    }
}
