<?php

namespace App\Filament\Pages;

use App\Domain\Workspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class AuditTrail extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'audit';

    protected static ?string $title = 'Audit trail';

    protected static ?string $navigationLabel = 'Audit trail';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 10;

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

        return $user instanceof User && $user->active && $user->canDo('audit');
    }

    protected function getViewData(): array
    {
        return Workspace::data(auth()->user(), 'audit');
    }
}
