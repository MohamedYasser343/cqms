<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Reports extends Page
{
    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'reports';

    protected static ?string $title = 'Reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 8;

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
        return auth()->user()?->active && auth()->user()->canDo('reports') ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'reports');
    }
}
