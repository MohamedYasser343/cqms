<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        View::composer(['components.field', 'components.stock-lines', 'components.commerce-payment'], static function (BladeView $view): void {
            $request = request();
            if (! $request->attributes->has('cqms.display-settings')) {
                $request->attributes->set('cqms.display-settings', DB::table('settings')->pluck('value', 'key')->all());
            }
            $view->with('displaySettings', $request->attributes->get('cqms.display-settings'));
        });
    }
}
