<?php

namespace App\Filament\Pages;

use App\Domain\Corrections;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Management extends Page
{
    protected string $view = 'filament.pages.management';

    protected static ?string $slug = 'manage';

    protected static ?string $title = 'Manage';

    protected static ?string $navigationLabel = 'Manage';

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

        return $user instanceof User && $user->active && ($user->canDo('staff') || $user->canDo('catalog') || $user->canDo('approve') || $user->canDo('audit'));
    }

    protected function getViewData(): array
    {
        return ['user' => auth()->user(), 'pendingReviews' => Approvals::canAccess() ? Corrections::pendingReviewCount() : 0];
    }
}
