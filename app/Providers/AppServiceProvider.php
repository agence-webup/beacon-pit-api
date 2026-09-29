<?php

namespace App\Providers;

use App\Services\Weather\OpenWeatherService;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\Display\DisplayConnectionRegistry;
use App\Support\Modules\ModulePresetRegistry;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\PreviewSourceRegistry;
use App\Support\Preview\PreviewWeatherContext;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\ServiceProvider;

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
        FilamentTimezone::set(config('app.display_timezone'));
    }
}
