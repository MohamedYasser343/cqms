<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class MyAttendance extends Page
{
    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'attendance';

    protected static ?string $title = 'My attendance';

    protected static ?string $navigationLabel = 'My attendance';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 6;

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
        return Workspace::data(auth()->user(), 'attendance');
    }
}
