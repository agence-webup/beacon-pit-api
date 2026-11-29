<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Http\Controllers\UserLocaleController;
use App\Http\Middleware\SetUserLocale;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\InitialsAvatarProvider;
use App\Support\Filament\NavigationBadges;
use App\Support\Locale;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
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
            ->profile(EditProfile::class)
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
            // Not `navigationGroups(BeaconPitNavigationGroup::class)`: Filament would read the labels as the application
            // boots, before the language of the signed-in user is known.
            ->navigationGroups(array_reduce(
                BeaconPitNavigationGroup::cases(),
                fn (array $groups, BeaconPitNavigationGroup $group): array => [...$groups, $group->name => NavigationGroup::make()->label(fn (): string => $group->getLabel())],
                [],
            ))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.tokens.reveal')->render())
            // Live counters of the menu (Laravel Reverb), only when broadcasting is on.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => config('broadcasting.default') === 'reverb' ? view('filament.navigation.live')->render() : '')
            // Language entries of the menu opened by the avatar: every language but the current one.
            ->userMenuItems(array_map(
                fn (string $locale, string $label): Action => Action::make('locale-'.$locale)
                    ->label($label)
                    ->icon(Heroicon::OutlinedLanguage)
                    ->url(fn (): string => route('filament.admin.locale', $locale))
                    ->postToUrl()
                    ->visible(fn (): bool => auth()->user()?->preferredLocale() !== $locale),
                Locale::all(),
                Locale::labels(),
            ))
            ->authenticatedRoutes(function (): void {
                Route::get('navigation-badges', fn () => response()->json(NavigationBadges::render()))->name('navigation-badges');
                Route::post('locale/{locale}', UserLocaleController::class)->name('locale');
            })
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                SetUserLocale::class,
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
