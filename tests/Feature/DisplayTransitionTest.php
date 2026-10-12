<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Support\ContentType;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayPayload;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Display\DisplayTransition;
use App\Support\Modules\ContentModuleSync;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use App\Support\Preview\PixelBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayTransitionTest extends TestCase
{
    use RefreshDatabase;

    private Display $display;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-01 10:00:00', 'Europe/Paris'));
        $this->display = Display::factory()->create();
    }

    #[Test]
    public function a_static_item_has_no_transition_of_its_own(): void
    {
        $this->assertNull(DisplayTransition::forItem(new PlaylistItem(['display_mode' => PlaylistDisplayMode::Static])));
    }

    #[Test]
    public function a_fade_item_fades_and_ignores_the_direction(): void
    {
        $item = new PlaylistItem(['display_mode' => PlaylistDisplayMode::Fade, 'direction' => PlaylistDirection::Up]);

        $this->assertSame(['type' => 'fade', 'duration_ms' => 500], DisplayTransition::forItem($item));
    }

    #[Test]
    public function a_slide_item_slides_to_the_left_by_default_for_its_own_duration(): void
    {
        $this->assertSame(
            ['type' => 'slide', 'direction' => 'left', 'duration_ms' => 500],
            DisplayTransition::forItem(new PlaylistItem(['display_mode' => PlaylistDisplayMode::Slide])),
        );
        $this->assertSame(
            ['type' => 'slide', 'direction' => 'down', 'duration_ms' => 250],
            DisplayTransition::forItem(new PlaylistItem(['display_mode' => PlaylistDisplayMode::Slide, 'direction' => 'down', 'transition_duration_ms' => 250])),
        );
    }

    #[Test]
    public function the_duration_is_kept_within_sensible_bounds(): void
    {
        $slow = DisplayTransition::forItem(new PlaylistItem(['display_mode' => PlaylistDisplayMode::Fade, 'transition_duration_ms' => 5000]));
        $fast = DisplayTransition::forItem(new PlaylistItem(['display_mode' => PlaylistDisplayMode::Fade, 'transition_duration_ms' => 10]));

        $this->assertSame(DisplayTransition::MaxDurationMs, $slow['duration_ms']);
        $this->assertSame(DisplayTransition::MinDurationMs, $fast['duration_ms']);
    }

    #[Test]
    public function a_payload_carries_its_transition_but_an_alert_always_appears_at_once(): void
    {
        $transition = DisplayTransition::default();
        $content = new Content(['content_type' => ContentType::Drawing, 'name' => 'A']);
        $alert = new Content(['content_type' => ContentType::Alert, 'name' => 'B']);

        $this->assertSame($transition, DisplayPayload::fromContent($content, PixelBuffer::blank(), 30, transition: $transition)['transition']);
        $this->assertArrayNotHasKey('transition', DisplayPayload::fromContent($alert, PixelBuffer::blank(), 30, transition: $transition));
        $this->assertArrayNotHasKey('transition', DisplayPayload::fromContent($content, PixelBuffer::blank(), 30));
    }

    #[Test]
    public function changing_the_fixed_display_fades_in_by_default(): void
    {
        $payload = app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));

        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], $payload['transition']);
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], DisplayFrame::query()->sole()->payload['transition']);
    }

    #[Test]
    public function stopping_the_display_fades_to_black(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $broadcaster->stop($this->display);

        $frame = DisplayFrame::query()->latest('id')->first();
        $this->assertSame('clear', $frame->payload['type']);
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], $frame->payload['transition']);
    }

    #[Test]
    public function a_playlist_starts_with_the_transition_of_its_first_item_or_the_default_fade(): void
    {
        $slide = $this->playlist([['A', PlaylistDisplayMode::Slide, PlaylistDirection::Right, 500]]);
        $static = $this->playlist([['B', PlaylistDisplayMode::Static, null, null]]);

        $this->assertSame(
            ['type' => 'slide', 'direction' => 'right', 'duration_ms' => 500],
            app(DisplayBroadcaster::class)->showPlaylist($this->display, $slide)['transition'],
        );
        $this->assertSame(
            ['type' => 'fade', 'duration_ms' => 400],
            app(DisplayBroadcaster::class)->showPlaylist($this->display, $static)['transition'],
        );
    }

    #[Test]
    public function each_playlist_item_enters_with_its_own_transition(): void
    {
        $playlist = $this->playlist([
            ['A', PlaylistDisplayMode::Static, null, null],
            ['B', PlaylistDisplayMode::Slide, PlaylistDirection::Up, 1000],
            ['C', PlaylistDisplayMode::Fade, null, 500],
        ]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);
        $refresher = app(DisplayStreamRefresher::class);

        $this->settle();
        $this->travel(11)->seconds();
        $refresher->refreshDue();
        $this->assertSame(
            ['type' => 'slide', 'direction' => 'up', 'duration_ms' => 1000],
            $this->pendingFrame()->payload['transition'],
        );

        $this->settle();
        $this->travel(11)->seconds();
        $refresher->refreshDue();
        $this->assertSame(['type' => 'fade', 'duration_ms' => 500], $this->pendingFrame()->payload['transition']);

        $this->settle();
        $this->travel(11)->seconds();
        $refresher->refreshDue();
        $this->assertArrayNotHasKey('transition', $this->pendingFrame()->payload);
    }

    #[Test]
    public function an_alert_in_a_playlist_appears_without_transition(): void
    {
        $playlist = $this->playlist([['A', PlaylistDisplayMode::Static, null, null]]);
        $alert = Content::factory()->create(['enabled' => true, 'content_type' => ContentType::Alert]);
        PlaylistItem::factory()->for($playlist)->for($alert)->create([
            'order' => 2,
            'duration_seconds' => 10,
            'display_mode' => PlaylistDisplayMode::Fade,
            'enabled' => true,
        ]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist->refresh());

        $this->settle();
        $this->travel(11)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame('ALERT', $this->pendingFrame()->payload['mode']);
        $this->assertArrayNotHasKey('transition', $this->pendingFrame()->payload);
    }

    #[Test]
    public function refreshing_the_same_content_replaces_it_without_transition(): void
    {
        $content = $this->content('A');
        app(DisplayBroadcaster::class)->show($this->display, $content);
        $this->settle();

        app(ContentModuleSync::class)->sync($content, 'text', ['message' => 'B']);
        DisplayStream::query()->update(['needs_refresh' => true]);

        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertArrayNotHasKey('transition', $this->pendingFrame()->payload);
    }

    #[Test]
    public function the_end_of_a_temporary_display_fades_back_to_what_it_covered(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $broadcaster->show($this->display, $this->content('B'), 10);
        $this->settle();

        $this->travel(11)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame('display', $this->pendingFrame()->payload['type']);
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], $this->pendingFrame()->payload['transition']);
    }

    #[Test]
    public function a_panel_that_reconnects_gets_its_content_without_transition(): void
    {
        app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        $this->settle();

        app(DisplayStreamRefresher::class)->resend($this->display->id);

        $this->assertArrayNotHasKey('transition', $this->pendingFrame()->payload);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string|null, 3: int|null}>  $items  Message, mode, direction, transition duration (ms).
     */
    private function playlist(array $items): Playlist
    {
        $playlist = Playlist::factory()->create(['enabled' => true]);
        $order = 1;

        foreach ($items as [$message, $mode, $direction, $durationMs]) {
            PlaylistItem::factory()->for($playlist)->for($this->content($message))->create([
                'order' => $order++,
                'duration_seconds' => 10,
                'display_mode' => $mode,
                'direction' => $direction,
                'transition_duration_ms' => $durationMs,
                'enabled' => true,
            ]);
        }

        return $playlist->load('items.content');
    }

    private function content(string $message): Content
    {
        $content = Content::factory()->create(['name' => "Texte {$message}", 'enabled' => true]);

        return app(ContentModuleSync::class)->sync($content, 'text', ['message' => $message]);
    }

    private function settle(): void
    {
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        DisplayStream::query()->update(['last_refreshed_at' => now()]);
    }

    private function pendingFrame(): DisplayFrame
    {
        return DisplayFrame::query()->where('status', DisplayFrame::Pending)->latest('id')->firstOrFail();
    }
}
