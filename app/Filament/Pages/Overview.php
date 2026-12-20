<?php

namespace App\Filament\Pages;

use App\Domain\DailyWorkspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Overview extends Page
{
    protected string $view = 'filament.pages.daily-work';

    protected static ?string $slug = 'dashboard';

    protected static ?string $title = 'Today';

    protected static ?string $navigationLabel = 'Today';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 0;

    public function getTitle(): string|Htmlable
    {
        return __(static::$title);
    }

    public function getHeading(): ?string
    {
        return null;
    }

    public static function getNavigationLabel(): string
    {
        return __(static::$navigationLabel);
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->active;
    }

    protected function getViewData(): array
    {
        return DailyWorkspace::data(auth()->user());
    }
}
