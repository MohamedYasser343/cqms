<?php

namespace App\Filament\Pages;

use App\Domain\Attendance as AttendanceRecords;
use App\Models\User;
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
        $user = auth()->user();

        return $user instanceof User && $user->active && $user->canDo('view_schedule');
    }

    protected function getViewData(): array
    {
        return AttendanceRecords::data(auth()->user());
    }
}
