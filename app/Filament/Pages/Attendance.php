<?php

namespace App\Filament\Pages;

use App\Domain\Attendance as AttendanceRecords;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Attendance extends Page
{
    protected string $view = 'filament.pages.attendance';

    protected static ?string $slug = 'attendance';

    protected static ?string $title = 'Attendance';

    protected static ?string $navigationLabel = 'Attendance';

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
        return auth()->user()?->active && auth()->user()->canDo('view_schedule') ?? false;
    }

    protected function getViewData(): array
    {
        return AttendanceRecords::data(auth()->user());
    }
}
