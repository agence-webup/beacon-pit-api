<?php

namespace App\Providers;

use App\Models\Content;
use App\Models\ContentElement;
use App\Models\PixelArt;
use App\Services\Weather\OpenWeatherService;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\Display\DisplayConnectionRegistry;
use App\Support\Display\DisplayStreamInvalidator;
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

        Content::saved(fn (Content $content) => app(DisplayStreamInvalidator::class)->contentSaved($content));
        Content::deleting(fn (Content $content) => app(DisplayStreamInvalidator::class)->contentDeleting($content));
        ContentElement::saved(fn (ContentElement $element) => app(DisplayStreamInvalidator::class)->elementChanged($element));
        ContentElement::deleted(fn (ContentElement $element) => app(DisplayStreamInvalidator::class)->elementChanged($element));
        PixelArt::created(fn () => app(DisplayStreamInvalidator::class)->pixelArtReceived());
    }
}
