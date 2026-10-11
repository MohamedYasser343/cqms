<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class WeeklySchedule extends Page
{
    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'schedule';

    protected static ?string $title = 'Weekly schedule';

    protected static ?string $navigationLabel = 'Weekly schedule';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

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
        return auth()->user()?->active && auth()->user()->canDo('attendance') ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'schedule');
    }
}
