<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PixelBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DatetimeModulePreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Paris']);
    }

    #[Test]
    public function synced_datetime_content_previews_the_clock_and_the_date(): void
    {
        $content = Content::factory()->create([
            'name' => 'Horloge',
            'content_type' => ContentType::Weather,
        ]);

        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Datetime, []);
        $preview = $this->preview($synced);

        $this->assertSame('Horloge', $synced->name);
        $this->assertSame(ContentType::Datetime, $synced->content_type);
        $this->assertSame(ContentType::Datetime, $synced->moduleSettings()->module);
        $this->assertSame('both', $synced->moduleSettings()->parameters['display']);
        $this->assertSame('H:i', $synced->moduleSettings()->parameters['time_format']);
        $this->assertSame('d/m/Y', $synced->moduleSettings()->parameters['date_format']);
        $this->assertSame('center', $synced->moduleSettings()->parameters['layout']);
        $this->assertSame('#FFFFFF', $synced->moduleSettings()->parameters['color']);
        $this->assertCount(2, $synced->elements);
        $this->assertSame('datetime.time', $synced->elements[0]->data['source']);
        $this->assertSame('H:i', $synced->elements[0]->data['format']);
        $this->assertSame(16, $synced->elements[0]->data['size']);
        $this->assertSame('datetime.date', $synced->elements[1]->data['source']);
        $this->assertSame('d/m/Y', $synced->elements[1]->data['format']);

        $this->assertSame(64, $preview->width);
        $this->assertSame(32, $preview->height);
        $this->assertSame('#FFFFFF', $preview->get(6, 4));
        $this->assertNull($preview->get(5, 4));
        $this->assertSame('#FFFFFF', $preview->get(3, 21));
        $this->assertNull($preview->get(2, 21));
        $this->assertStringContainsString(
            '<rect x="6" y="4" width="1" height="1" fill="#FFFFFF"/>',
            $preview->toSvg(),
        );
    }

    #[Test]
    public function time_only_preview_moves_the_clock_and_leaves_the_date_area_unlit(): void
    {
        $content = Content::factory()->create();

        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Datetime, [
            'display' => 'time',
        ]);
        $preview = $this->preview($synced);

        $this->assertCount(1, $synced->elements);
        $this->assertSame('datetime.time', $synced->elements->sole()->data['source']);
        $this->assertSame('#FFFFFF', $preview->get(6, 9));
        $this->assertNull($preview->get(6, 4));
        $this->assertNull($preview->get(3, 21));
    }

    #[Test]
    public function top_layout_draws_the_clock_at_the_upper_left(): void
    {
        $content = Content::factory()->create();

        $synced = app(ContentModuleSync::class)->sync($content, ContentType::Datetime, [
            'layout' => 'top',
            'color' => '#FF0000',
        ]);
        $preview = $this->preview($synced);

        $this->assertSame('#FF0000', $preview->get(3, 1));
        $this->assertNull($preview->get(6, 4));
    }

    #[Test]
    public function invalid_layout_is_rejected_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Weather,
        ]);
        $element = ContentElement::factory()->for($content)->create();

        try {
            app(ContentModuleSync::class)->sync($content, ContentType::Datetime, [
                'layout' => 'canvas',
            ]);
            $this->fail('An unknown datetime layout should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('layout', $exception->errors());
        }

        $content->refresh();

        $this->assertSame(ContentType::Weather, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertModelExists($element);
    }

    private function preview(Content $content): PixelBuffer
    {
        return app(PanelPreview::class)->renderContent(
            $content,
            Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'),
        );
    }
}
