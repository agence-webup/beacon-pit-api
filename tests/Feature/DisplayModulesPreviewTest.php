<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\ModulePresetRegistry;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\PanelPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayModulesPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Paris']);
    }

    #[Test]
    public function synced_weather_content_previews_the_sample_scene(): void
    {
        $this->fakeOpenWeather();

        $content = Content::factory()->create([
            'content_type' => ContentType::Datetime,
        ]);

        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Weather, [
            'city' => 'TROYES',
        ]);
        $preview = app(PanelPreview::class)->renderContent(
            $synced,
            Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'),
        );

        $this->assertSame(ContentType::Weather, $synced->content_type);
        $this->assertSame(ContentType::Weather, $synced->moduleSettings()->module);
        $this->assertSame('TROYES', $synced->moduleSettings()->parameters['city']);
        $this->assertSame('weather.temperature', $synced->elements[1]->data['source']);
        $this->assertSame('#FFFFFF', $preview->get(14, 7));
        $this->assertSame('#FFFFFF', $preview->get(4, 14));
    }

    #[Test]
    public function orders_preset_syncs_a_stats_content(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(includeAwaitingData: true));
        $preset = (new ModulePresetRegistry(includeAwaitingData: true))->get('orders-today');
        $content = Content::factory()->create();

        $synced = app(ContentModuleSync::class)->sync($content, $preset->module, $preset->parameters);

        $this->assertSame(ContentType::Stats, $synced->content_type);
        $this->assertSame('stats.orders.today.count', $synced->elements->sole()->data['source']);
        $this->assertSame('{value} CMD', $synced->elements->sole()->data['format']);
    }

    #[Test]
    public function invalid_weather_temperature_format_is_rejected_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Datetime,
        ]);
        $element = ContentElement::factory()->for($content)->create();

        try {
            app(ContentModuleSync::class)->sync($content, ContentType::Weather, [
                'temperature_format' => 'kelvin',
            ]);
            $this->fail('An unknown weather temperature format should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('temperature_format', $exception->errors());
        }

        $content->refresh();

        $this->assertSame(ContentType::Datetime, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertModelExists($element);
    }
}
