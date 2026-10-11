<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Overview extends Page
{
    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'dashboard';

    protected static ?string $title = 'Overview';

    protected static ?string $navigationLabel = 'Overview';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 0;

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
        return auth()->user()?->active ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'dashboard');
    }
}
