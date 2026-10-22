<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Services\Weather\OpenWeatherException;
use App\Services\Weather\OpenWeatherService;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PlaylistPreview;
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
    public function a_failing_openweather_is_not_asked_again_for_a_minute(): void
    {
        Http::fake(['api.openweathermap.org/*' => Http::response(['message' => 'Invalid API key'], 401)]);
        $service = app(OpenWeatherService::class);

        foreach (range(1, 3) as $attempt) {
            try {
                $service->current();
                $this->fail('The failure was not reported.');
            } catch (OpenWeatherException) {
                // expected
            }
        }

        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        Cache::flush();
        $this->expectException(OpenWeatherException::class);
        $service->current();
    }

    #[Test]
    public function the_uv_index_is_read_from_the_value_of_the_json_answer(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'name' => 'Troyes',
                'main' => ['temp' => 20, 'humidity' => 50],
                'weather' => [['main' => 'Clear']],
                'coord' => ['lat' => 48.29, 'lon' => 4.07],
            ]),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response(['value' => 4.5]),
        ]);

        $this->assertSame(4.5, app(OpenWeatherService::class)->current()->uvIndex);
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
        $this->assertSame('PLUIE', $registry->resolve('weather.conditions', '{value}', $at));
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
        $this->assertSame('NUAGEUX', $registry->resolve('weather.conditions', '{value}', $at));
        $this->assertNotEmpty($preview->litPixels());

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request->data()['q'] ?? null) === 'Troyes,FR');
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

        Http::assertSent(fn (Request $request): bool => ($request->data()['q'] ?? null) === 'Lyon,FR');
    }

    #[Test]
    public function conditions_are_shown_in_the_application_language_within_the_panel_width(): void
    {
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');
        $registry = app(PreviewSourceRegistry::class);
        $main = '';

        Http::fake(['api.openweathermap.org/data/2.5/weather*' => function () use (&$main) {
            return Http::response([
                'name' => 'Troyes',
                'main' => ['temp' => 20.0, 'humidity' => 50],
                'weather' => [['main' => $main]],
            ]);
        }]);

        foreach ([
            'Thunderstorm' => 'ORAGE',
            'Clear' => 'DEGAGE',
            'Somethingnew' => 'SOMETHINGN',
        ] as $main => $label) {
            Cache::flush();

            $this->assertSame($label, $registry->resolve('weather.conditions', '{value}', $at));
        }
    }

    #[Test]
    public function weather_preview_sources_show_dashes_when_openweather_fails(): void
    {
        config(['services.openweather.key' => null]);
        Http::fake();

        $registry = app(PreviewSourceRegistry::class);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $this->assertSame('--', $registry->resolve('weather.temperature', '{value}C', $at));
        $this->assertSame('--', $registry->resolve('weather.conditions', '{value}', $at));
        $this->assertSame('--', $registry->resolve('weather.humidity', '{value}%', $at));
        $this->assertSame('--', $registry->resolve('weather.wind', '{value}KMH', $at));
        $this->assertSame('--', $registry->resolve('weather.uv', 'UV{value}', $at));

        Http::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function fakeWeather(): array
    {
        return [
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'name' => 'Paris',
                'main' => ['temp' => 20.0, 'humidity' => 50],
                'weather' => [['main' => 'Clear', 'description' => 'clear sky']],
                'wind' => ['speed' => 1.0],
                'coord' => ['lat' => 48.85, 'lon' => 2.35],
            ]),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('4'),
        ];
    }

    private function sentCities(): array
    {
        return Http::recorded()
            ->map(fn (array $pair): ?string => $pair[0]->data()['q'] ?? null)
            ->filter()
            ->values()
            ->all();
    }

    #[Test]
    public function playlist_preview_uses_each_weather_content_city(): void
    {
        Http::fake($this->fakeWeather());

        $playlist = Playlist::factory()->create();

        foreach (['PARIS', 'REIMS'] as $order => $city) {
            $content = Content::factory()->create(['name' => "Météo {$city}"]);
            app(ContentModuleSync::class)->sync($content, ContentType::Weather, ['city' => $city]);
            PlaylistItem::factory()->for($playlist)->for($content)->create(['order' => $order + 1]);
        }

        app(PlaylistPreview::class)->frames($playlist->fresh());

        $this->assertSame(['Paris,FR', 'Reims,FR'], $this->sentCities());
    }

    #[Test]
    public function module_preview_uses_the_form_city(): void
    {
        Http::fake($this->fakeWeather());

        app(ModulePreview::class)->render(ContentType::Weather, ['city' => 'PARIS']);

        $this->assertSame(['Paris,FR'], $this->sentCities());
    }

    #[Test]
    public function weather_city_does_not_leak_into_the_next_render(): void
    {
        Http::fake($this->fakeWeather());

        $weather = Content::factory()->create();
        app(ContentModuleSync::class)->sync($weather, ContentType::Weather, ['city' => 'PARIS']);
        $other = Content::factory()->create();
        app(ContentModuleSync::class)->sync($other, ContentType::Weather, ['city' => 'REIMS']);

        $preview = app(PanelPreview::class);
        $preview->renderContent($weather->fresh());
        $preview->renderContent($other->fresh());
        $this->assertSame(['Paris,FR', 'Reims,FR'], $this->sentCities());

        Cache::flush();
        Http::fake($this->fakeWeather());
        app(PanelPreview::class)->render([]);
        app(PreviewSourceRegistry::class)->resolve('weather.temperature', '{value}', Carbon::now());

        $this->assertSame(['Troyes,FR'], $this->sentCities());
    }

    #[Test]
    public function unknown_city_shows_dashes_instead_of_a_reading(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response(['cod' => '404', 'message' => 'city not found'], 404),
        ]);

        $content = Content::factory()->create();
        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Weather, ['city' => 'ZZZZ']);

        $preview = app(PanelPreview::class)->renderContent($synced);

        $this->assertNotEmpty($preview->litPixels());
        $this->assertSame('--', app(PreviewSourceRegistry::class)->resolve('weather.temperature', '{value}C', Carbon::now()));
    }
}
