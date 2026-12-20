<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Administration extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'administration';

    protected static ?string $title = 'Administration';

    protected static ?string $navigationLabel = 'Administration';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 9;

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

        return $user instanceof User && $user->active && $user->canDo('admin');
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'administration');
    }
}
