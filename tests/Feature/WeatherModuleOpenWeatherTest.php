<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WeatherModuleOpenWeatherTest extends TestCase
{
    use RefreshDatabase;

    private const ApiKey = 'test-openweather-key-0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'services.openweather.key' => self::ApiKey,
            'services.openweather.city' => 'Troyes,FR',
            'services.openweather.cache_seconds' => 600,
        ]);
    }

    #[Test]
    public function weather_preview_sources_read_openweather_and_apply_formats(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'name' => 'Troyes',
                'main' => ['temp' => 21.4, 'humidity' => 55],
                'weather' => [['main' => 'Rain', 'description' => 'light rain']],
                'wind' => ['speed' => 5],
            ]),
        ]);

        $registry = app(PreviewSourceRegistry::class);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $this->assertSame('21C', $registry->resolve('weather.temperature', '{value}C', $at));
        $this->assertSame('RAIN', $registry->resolve('weather.conditions', '{value}', $at));
        $this->assertSame('55%', $registry->resolve('weather.humidity', '{value}%', $at));
        $this->assertSame('18KM', $registry->resolve('weather.wind', '{value}KM', $at));

        Http::assertSentCount(1);
    }

    #[Test]
    public function synced_weather_content_previews_openweather_values(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'name' => 'Troyes',
                'main' => ['temp' => 18.0, 'humidity' => 64],
                'weather' => [['main' => 'Clouds', 'description' => 'broken clouds']],
                'wind' => ['speed' => 3.5],
            ]),
        ]);

        $content = Content::factory()->create([
            'content_type' => ContentType::Datetime,
        ]);

        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Weather, [
            'city' => 'TROYES',
            'show_humidity' => true,
            'show_wind' => true,
            'show_conditions' => true,
        ]);

        $preview = app(PanelPreview::class)->renderContent(
            $synced,
            Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'),
        );

        $registry = app(PreviewSourceRegistry::class);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $this->assertSame('18C', $registry->resolve('weather.temperature', '{value}C', $at));
        $this->assertSame('CLOUDS', $registry->resolve('weather.conditions', '{value}', $at));
        $this->assertNotEmpty($preview->litPixels());

        Http::assertSentCount(1);
    }

    #[Test]
    public function weather_preview_sources_fall_back_to_samples_when_openweather_fails(): void
    {
        config(['services.openweather.key' => null]);
        Http::fake();

        $registry = app(PreviewSourceRegistry::class);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $this->assertSame('18C', $registry->resolve('weather.temperature', '{value}C', $at));
        $this->assertSame('NUAGEUX', $registry->resolve('weather.conditions', '{value}', $at));
        $this->assertSame('64%', $registry->resolve('weather.humidity', '{value}%', $at));
        $this->assertSame('12KM', $registry->resolve('weather.wind', '{value}KM', $at));

        Http::assertNothingSent();
    }
}
