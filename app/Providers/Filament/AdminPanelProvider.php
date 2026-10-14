<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\InitialsAvatarProvider;
use App\Support\Filament\NavigationBadges;
use Filament\Auth\MultiFactor\App\AppAuthentication;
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
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login(Login::class)
            ->passwordReset(RequestPasswordReset::class)
            ->profile()
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // Switched off for now (ADMIN_MFA_ENABLED): no provider means no set-up screen and no code at sign-in.
            ->multiFactorAuthentication(
                fn (): array => config('auth.admin_mfa_enabled') ? [AppAuthentication::make()->recoverable()] : [],
                isRequired: fn (): bool => (bool) config('auth.admin_mfa_required'),
            )
            ->brandName(config('app.name'))
            ->favicon(asset('favicon.ico'))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->navigationGroups(BeaconPitNavigationGroup::class)
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.tokens.reveal')->render())
            // Live counters of the menu (Laravel Reverb), only when broadcasting is on.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => config('broadcasting.default') === 'reverb' ? view('filament.navigation.live')->render() : '')
            ->authenticatedRoutes(fn () => Route::get('navigation-badges', fn () => response()->json(NavigationBadges::render()))->name('navigation-badges'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
