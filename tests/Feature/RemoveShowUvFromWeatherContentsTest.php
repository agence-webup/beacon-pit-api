<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RemoveShowUvFromWeatherContentsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_weather_content_that_still_stores_the_uv_option_is_generated_again_without_it(): void
    {
        $content = Content::factory()->create(['content_type' => ContentType::Weather]);
        app(ContentModuleSync::class)->sync($content, ContentType::Weather, ['show_humidity' => true]);

        $stored = $content->fresh();
        $parameters = $stored->moduleSettings()->parameters;
        $stored->forceFill(['settings' => ['module' => ContentType::Weather, 'parameters' => $parameters + ['show_uv' => true]]])->save();
        $stored->elements()->create(['element_type' => 'text', 'position_x' => 1, 'position_y' => 1, 'width' => 62, 'height' => 8, 'sort_order' => 9, 'data' => ['text' => '', 'source' => 'weather.uv', 'format' => 'UV{value}']]);

        (require database_path('migrations/2026_10_22_132756_remove_show_uv_from_weather_contents.php'))->up();

        $migrated = $content->fresh()->load('elements');

        $this->assertArrayNotHasKey('show_uv', $migrated->moduleSettings()->parameters);
        $this->assertTrue($migrated->moduleSettings()->parameters['show_humidity']);
        $this->assertNotContains('weather.uv', $migrated->elements->map(fn ($element) => $element->data['source'] ?? null)->all());
    }

    #[Test]
    public function other_contents_are_left_alone(): void
    {
        $content = Content::factory()->create(['content_type' => ContentType::Weather]);
        app(ContentModuleSync::class)->sync($content, ContentType::Weather, []);
        $elementIds = $content->fresh()->elements->pluck('id')->all();

        (require database_path('migrations/2026_10_22_132756_remove_show_uv_from_weather_contents.php'))->up();

        $this->assertSame($elementIds, $content->fresh()->elements->pluck('id')->all());
    }
}
