<?php

namespace App\Providers;

use App\Domain\Attendance;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(Login::class, static function (Login $event): void {
            if ($event->user instanceof User) {
                (new Attendance($event->user))->login();
            }
        });
        View::composer(['components.field', 'components.stock-lines', 'components.commerce-payment'], static function (BladeView $view): void {
            $request = request();
            if (! $request->attributes->has('cqms.display-settings')) {
                $request->attributes->set('cqms.display-settings', DB::table('settings')->pluck('value', 'key')->all());
            }
            $view->with('displaySettings', $request->attributes->get('cqms.display-settings'));
        });
    }
}
