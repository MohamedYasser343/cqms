<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class MyWork extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'work';

    protected static ?string $title = 'My work';

    protected static ?string $navigationLabel = 'My work';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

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
        return auth()->user()?->active && auth()->user()->canDo('work') ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'work');
    }
}
