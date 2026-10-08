<?php

namespace App\Providers;

use App\Filament\Pages\Auth\Login;
use App\Models\Composition;
use App\Models\Content;
use App\Models\ContentElement;
use App\Models\PixelArt;
use App\Services\Weather\OpenWeatherService;
use App\Support\Composition\CompositionContentSync;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\Display\DisplayConnectionRegistry;
use App\Support\Display\DisplayStreamInvalidator;
use App\Support\Modules\ModulePresetRegistry;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\PreviewSourceRegistry;
use App\Support\Preview\PreviewWeatherContext;
use App\Support\ProductionGuard;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login as LoggedIn;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ContentElementRegistry::class);
        $this->app->singleton(DisplayConnectionRegistry::class);
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(ModulePresetRegistry::class);
        $this->app->singleton(OpenWeatherService::class);
        $this->app->singleton(PreviewWeatherContext::class);
        $this->app->singleton(PreviewSourceRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The WebSocket server and the scheduler are console processes that serve no page: the guard protects the web app.
        if ($this->app->isProduction() && ! $this->app->runningInConsole()) {
            ProductionGuard::assertSafe();
            URL::forceHttps();
        }

        FilamentTimezone::set(config('app.display_timezone'));

        // In production a password found in a public breach is refused too (the check fails open when unreachable).
        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(12)->letters()->numbers()->uncompromised()
            : Password::min(12)->letters()->numbers());

        // Failed sign-ins count against the account (see the admin Login page), a successful one clears them.
        Event::listen(Failed::class, fn (Failed $event) => RateLimiter::hit(Login::lockoutKey((string) ($event->credentials['email'] ?? '')), Login::Window));
        Event::listen(LoggedIn::class, fn (LoggedIn $event) => RateLimiter::clear(Login::lockoutKey((string) $event->user->email)));

        // Senders are limited per key and, against floods of unknown keys, per address.
        RateLimiter::for('senders', function (Request $request): array {
            $key = $request->bearerToken();

            return [
                Limit::perMinute((int) config('senders.rate_limit.per_key', 120))->by('key:'.($key === null ? 'none' : hash('sha256', $key))),
                Limit::perMinute((int) config('senders.rate_limit.per_ip', 300))->by('ip:'.$request->ip()),
            ];
        });

        Content::saved(fn (Content $content) => app(DisplayStreamInvalidator::class)->contentSaved($content));
        Content::deleting(fn (Content $content) => app(DisplayStreamInvalidator::class)->contentDeleting($content));
        ContentElement::saved(fn (ContentElement $element) => app(DisplayStreamInvalidator::class)->elementChanged($element));
        ContentElement::deleted(fn (ContentElement $element) => app(DisplayStreamInvalidator::class)->elementChanged($element));
        Composition::saved(fn (Composition $composition) => app(CompositionContentSync::class)->compositionSaved($composition));
        PixelArt::created(fn () => app(DisplayStreamInvalidator::class)->pixelArtReceived());
    }
}
