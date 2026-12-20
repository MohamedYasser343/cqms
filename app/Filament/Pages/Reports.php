<?php

namespace App\Filament\Pages;

use App\Domain\Reporting;
use App\Domain\Workspace;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\QueryException;

class Reports extends Page
{
    protected string $view = 'filament.pages.workspace';

    protected static ?string $slug = 'reports';

    protected static ?string $title = 'Reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 8;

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

        return $user instanceof User && $user->active && $user->canDo('reports');
    }

    protected function getViewData(): array
    {
        try {
            return array_merge(Workspace::data(auth()->user(), 'reports'), Reporting::viewData());
        } catch (QueryException $exception) {
            report($exception);

            return ['section' => 'reports', 'user' => auth()->user(), 'settings' => [], 'report_error' => true];
        }
    }
}
