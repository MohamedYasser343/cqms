<?php

namespace App\Providers\Filament;

use App\Http\Middleware\ActiveUser;
use App\Http\Middleware\SetLocale;
use Filament\Auth\Pages\Login;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn () => __('Queen Library'))
            ->brandLogo(fn () => new HtmlString(view('components.brand')->render()))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('favicon.ico').'?v='.filemtime(public_path('favicon.ico')))
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn () => view('components.brand-mobile'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('components.counter-actions', ['menu' => true]))
            ->renderHook(PanelsRenderHook::TOPBAR_END, fn () => view('components.language-switch'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => view('components.login-banner'), [Login::class])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<link rel="stylesheet" href="'.asset('cqms.css').'?v='.filemtime(public_path('cqms.css')).'"><link rel="stylesheet" href="'.asset('cqms-brand.css').'?v='.filemtime(public_path('cqms-brand.css')).'"><link rel="stylesheet" href="'.asset('cqms-pages.css').'?v='.filemtime(public_path('cqms-pages.css')).'"><link rel="stylesheet" href="'.asset('cqms-print.css').'?v='.filemtime(public_path('cqms-print.css')).'" media="print"><script src="'.asset('cqms.js').'?v='.filemtime(public_path('cqms.js')).'" defer></script>'))
            ->homeUrl('/admin/dashboard')
            ->sidebarWidth('15.5rem')
            ->defaultThemeMode(ThemeMode::Light)
            ->colors([
                'primary' => Color::hex('#6336B8'),
                'info' => Color::hex('#007E8A'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([

            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([

            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                ActiveUser::class,
            ]);
    }
}
