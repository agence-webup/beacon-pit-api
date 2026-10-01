<?php

namespace Tests\Unit\Support\Display;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Display\DynamicDisplayRefresh;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DynamicDisplayRefreshTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function datetime_with_time_or_both_refreshes_every_second(): void
    {
        $refresh = app(DynamicDisplayRefresh::class);

        $time = $this->syncDatetime(['display' => 'time']);
        $both = $this->syncDatetime(['display' => 'both']);

        $this->assertSame(1, $refresh->intervalSeconds($time));
        $this->assertSame(1, $refresh->intervalSeconds($both));
    }

    #[Test]
    public function datetime_with_date_only_and_static_text_do_not_refresh(): void
    {
        $refresh = app(DynamicDisplayRefresh::class);

        $date = $this->syncDatetime(['display' => 'date']);
        $text = Content::factory()->create(['content_type' => ContentType::Drawing]);
        app(ContentModuleSync::class)->sync($text, 'text', ['message' => 'BONJOUR']);

        $this->assertNull($refresh->intervalSeconds($date));
        $this->assertNull($refresh->intervalSeconds($text));
    }

    #[Test]
    public function weather_refreshes_on_the_openweather_cache_interval(): void
    {
        config(['services.openweather.cache_seconds' => 600]);

        $weather = Content::factory()->create();
        app(ContentModuleSync::class)->sync($weather, ContentType::Weather, ['city' => 'PARIS']);

        $this->assertSame(600, app(DynamicDisplayRefresh::class)->intervalSeconds($weather->fresh()));

        config(['services.openweather.cache_seconds' => 120]);

        $this->assertSame(120, app(DynamicDisplayRefresh::class)->intervalSeconds($weather->fresh()));
    }

    #[Test]
    public function clock_weather_refreshes_every_second_like_the_clock(): void
    {
        $content = Content::factory()->create();
        app(ContentModuleSync::class)->sync($content, 'clock-weather', ['city' => 'PARIS']);

        $this->assertSame(1, app(DynamicDisplayRefresh::class)->intervalSeconds($content->fresh()));
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function syncDatetime(array $parameters): Content
    {
        $content = Content::factory()->create();

        return app(ContentModuleSync::class)->sync($content, ContentType::Datetime, $parameters);
    }
}
