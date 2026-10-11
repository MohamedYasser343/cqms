<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class AttendanceReview extends Page
{
    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'review';

    protected static ?string $title = 'Attendance review';

    protected static ?string $navigationLabel = 'Attendance review';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-circle';

    protected static ?int $navigationSort = 7;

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
        return auth()->user()?->active && auth()->user()->canDo('approve') ?? false;
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'review');
    }
}
