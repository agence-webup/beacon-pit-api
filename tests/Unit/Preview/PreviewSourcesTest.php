<?php

namespace Tests\Unit\Preview;

use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use App\Support\Preview\Sources\OpenWeatherPreviewSources;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PreviewSourcesTest extends TestCase
{
    #[Test]
    public function weather_sources_apply_a_value_mask_and_ignore_a_date_mask(): void
    {
        config(['app.display_timezone' => 'Europe/Paris']);
        Cache::flush();
        config(['services.openweather.key' => 'test-openweather-key-0123456789']);
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'name' => 'Troyes',
                'main' => ['temp' => 18.2, 'humidity' => 64],
                'weather' => [['main' => 'Clouds']],
            ]),
        ]);

        $registry = app(PreviewSourceRegistry::class);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $this->assertSame('18C', $registry->resolve('weather.temperature', '{value}C', $at));
        $this->assertSame('18', $registry->resolve('weather.temperature', 'H:i', $at));
        $this->assertSame('14:30', $registry->resolve('datetime.time', 'H:i', $at));
        $this->assertNull($registry->resolve('missing.source', '{value}', $at));
    }

    #[Test]
    public function sample_data_of_the_modules_awaiting_an_external_source_is_not_served_by_default(): void
    {
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');
        $default = app(PreviewSourceRegistry::class);
        $withSamples = new PreviewSourceRegistry(app(OpenWeatherPreviewSources::class), includeSampleData: true);

        foreach (['event.1.title', 'event.2.time'] as $key) {
            $this->assertFalse($default->has($key));
            $this->assertNull($default->resolve($key, '{value}', $at));
        }

        $this->assertSame('REUNION', $withSamples->resolve('event.1.title', '{value}', $at));
        $this->assertSame('16:00', $withSamples->resolve('event.2.time', '{value}', $at));
    }

    #[Test]
    public function preview_draws_accented_letters_without_their_accent(): void
    {
        $preview = app(PanelPreview::class)->render([
            new ContentElement([
                'element_type' => ContentElementType::Text,
                'position_x' => 0,
                'position_y' => 0,
                'width' => 8,
                'height' => 8,
                'data' => [
                    'text' => 'É',
                    'size' => 8,
                    'align' => 'left',
                    'color' => '#FFFFFF',
                ],
            ]),
        ]);

        $this->assertSame('#FFFFFF', $preview->get(0, 0));
    }

    #[Test]
    public function preview_draws_a_known_icon_and_an_image_frame(): void
    {
        $preview = app(PanelPreview::class)->render([
            new ContentElement([
                'element_type' => ContentElementType::Icon,
                'position_x' => 2,
                'position_y' => 12,
                'width' => 8,
                'height' => 8,
                'data' => ['icon' => 'cloud', 'size' => 8, 'color' => '#00FF00'],
            ]),
            new ContentElement([
                'element_type' => ContentElementType::Image,
                'position_x' => 8,
                'position_y' => 4,
                'width' => 48,
                'height' => 24,
                'color' => '#FFFFFF',
                'data' => ['source' => 'storage', 'path' => null, 'fit' => 'contain'],
            ]),
        ]);

        $this->assertSame('#00FF00', $preview->get(4, 14));
        $this->assertSame('#FFFFFF', $preview->get(8, 4));
        $this->assertNull($preview->get(10, 6));
    }
}
