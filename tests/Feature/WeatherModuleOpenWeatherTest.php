<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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
                'coord' => ['lat' => 48.29, 'lon' => 4.07],
            ]),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('6'),
        ]);

        $registry = app(PreviewSourceRegistry::class);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $this->assertSame('21C', $registry->resolve('weather.temperature', '{value}C', $at));
        $this->assertSame('RAIN', $registry->resolve('weather.conditions', '{value}', $at));
        $this->assertSame('55%', $registry->resolve('weather.humidity', '{value}%', $at));
        $this->assertSame('18KMH', $registry->resolve('weather.wind', '{value}KMH', $at));
        $this->assertSame('UV6', $registry->resolve('weather.uv', 'UV{value}', $at));

        Http::assertSentCount(2);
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
                'coord' => ['lat' => 48.29, 'lon' => 4.07],
            ]),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('3'),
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

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->data()['q'] === 'Troyes,FR');
    }

    #[Test]
    public function render_content_uses_the_module_city_instead_of_the_global_default(): void
    {
        config(['services.openweather.city' => 'Troyes,FR']);

        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'name' => 'Lyon',
                'main' => ['temp' => 22.0, 'humidity' => 40],
                'weather' => [['main' => 'Clear', 'description' => 'clear sky']],
                'wind' => ['speed' => 2.0],
                'coord' => ['lat' => 45.75, 'lon' => 4.85],
            ]),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('5'),
        ]);

        $content = Content::factory()->create();
        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Weather, [
            'city' => 'LYON',
        ]);

        app(PanelPreview::class)->renderContent($synced);

        Http::assertSent(fn (Request $request): bool => $request->data()['q'] === 'Lyon,FR');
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
        $this->assertSame('12KMH', $registry->resolve('weather.wind', '{value}KMH', $at));
        $this->assertSame('UV3', $registry->resolve('weather.uv', 'UV{value}', $at));

        Http::assertNothingSent();
    }
}
