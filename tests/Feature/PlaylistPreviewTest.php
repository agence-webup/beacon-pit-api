<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PlaylistPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlaylistPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Paris']);
    }

    #[Test]
    public function playlist_preview_renders_module_contents_in_item_order(): void
    {
        $this->fakeOpenWeather();

        $moment = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');
        $weather = Content::factory()->create(['name' => 'Météo']);
        $clock = Content::factory()->create(['name' => 'Horloge']);
        app(ContentModuleSync::class)->sync($weather, ContentType::Weather, []);
        app(ContentModuleSync::class)->sync($clock, ContentType::Datetime, []);
        $playlist = Playlist::factory()->create();
        PlaylistItem::factory()->for($playlist)->for($clock)->create([
            'order' => 2,
            'duration_seconds' => 8,
            'display_mode' => PlaylistDisplayMode::Slide,
            'direction' => PlaylistDirection::Left,
            'transition_duration_ms' => 300,
            'enabled' => false,
        ]);
        PlaylistItem::factory()->for($playlist)->for($weather)->create([
            'order' => 1,
            'duration_seconds' => 12,
            'display_mode' => PlaylistDisplayMode::Static,
            'enabled' => true,
        ]);

        $frames = app(PlaylistPreview::class)->frames($playlist->fresh(), $moment);

        $this->assertCount(2, $frames);
        $this->assertSame(1, $frames[0]->order);
        $this->assertSame('Météo', $frames[0]->contentName);
        $this->assertSame(12, $frames[0]->durationSeconds);
        $this->assertSame(PlaylistDisplayMode::Static, $frames[0]->displayMode);
        $this->assertTrue($frames[0]->enabled);
        $this->assertSame('#FFFFFF', $frames[0]->buffer->get(14, 7));
        $this->assertSame('#FFFFFF', $frames[0]->buffer->get(4, 14));
        $this->assertSame(
            app(PanelPreview::class)->renderContent($weather->fresh(), $moment)->toSvg(),
            $frames[0]->svg(1),
        );
        $this->assertSame(2, $frames[1]->order);
        $this->assertSame('Horloge', $frames[1]->contentName);
        $this->assertSame(8, $frames[1]->durationSeconds);
        $this->assertSame(PlaylistDisplayMode::Slide, $frames[1]->displayMode);
        $this->assertSame(PlaylistDirection::Left, $frames[1]->direction);
        $this->assertSame(300, $frames[1]->transitionDurationMs);
        $this->assertFalse($frames[1]->enabled);
        $this->assertSame('#FFFFFF', $frames[1]->buffer->get(6, 4));
        $this->assertStringContainsString('viewBox="0 0 64 32"', $frames[1]->svg());
        $this->assertStringContainsString('width="192"', $frames[1]->svg());
    }

    #[Test]
    public function playlist_preview_is_empty_when_the_playlist_has_no_items(): void
    {
        $playlist = Playlist::factory()->create();

        $this->assertSame([], app(PlaylistPreview::class)->frames($playlist));
    }
}
