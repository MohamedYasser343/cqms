<?php

namespace App\Filament\Pages;

use App\Domain\CommerceWorkspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Purchasing extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.purchasing';

    protected static ?string $slug = 'purchasing';

    protected static ?string $title = 'Record a purchase';

    protected static ?string $navigationLabel = 'Purchasing';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 4;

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

        return $user instanceof User && $user->active && ($user->canDo('purchasing') || $user->canDo('read'));
    }

    protected function getViewData(): array
    {
        return CommerceWorkspace::data(auth()->user(), 'purchasing');
    }
}
