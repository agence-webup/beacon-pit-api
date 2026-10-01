<?php

namespace Tests\Feature;

use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Filament\Resources\Playlists\Pages\ViewPlaylist;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayBroadcastException;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlaylistPlayerTest extends TestCase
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
    public function a_playlist_starts_with_its_first_item_and_its_duration(): void
    {
        $playlist = $this->playlist(['A' => 10, 'B' => 20]);

        $payload = app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);

        $this->assertSame(10, $payload['duration']);
        $stream = DisplayStream::query()->sole();
        $this->assertSame($playlist->id, $stream->playlist_id);
        $this->assertSame($playlist->items->first()->id, $stream->playlist_item_id);
        $this->assertSame($playlist->items->first()->content_id, $stream->content_id);
        $this->assertTrue(now()->addSeconds(10)->equalTo($stream->item_ends_at));
        $this->assertNull($stream->expires_at);
        $this->assertSame(DisplayEvent::Shown, DisplayEvent::query()->sole()->type);
    }

    #[Test]
    public function items_follow_each_other_in_order_and_loop(): void
    {
        $playlist = $this->playlist(['A' => 10, 'B' => 20]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);
        $refresher = app(DisplayStreamRefresher::class);
        $contentIds = $playlist->items->pluck('content_id')->all();

        $this->settle();
        $this->travel(9)->seconds();
        $this->assertSame(0, $refresher->refreshDue());

        $this->travel(2)->seconds();
        $this->assertSame(1, $refresher->refreshDue());
        $this->assertSame($contentIds[1], DisplayStream::query()->sole()->content_id);
        $this->assertSame($this->pixelsOf($contentIds[1]), $this->pendingFrame()->payload['pixels']);
        $this->assertSame(20, $this->pendingFrame()->payload['duration']);

        $this->settle();
        $this->travel(21)->seconds();
        $this->assertSame(1, $refresher->refreshDue());
        $this->assertSame($contentIds[0], DisplayStream::query()->sole()->content_id);
        $this->assertSame(10, $this->pendingFrame()->payload['duration']);
    }

    #[Test]
    public function disabled_items_and_items_with_a_disabled_content_are_skipped(): void
    {
        $playlist = $this->playlist(['A' => 10, 'B' => 10, 'C' => 10, 'D' => 10]);
        $items = $playlist->items;
        $items[1]->update(['enabled' => false]);
        $items[2]->content->update(['enabled' => false]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);

        $this->settle();
        $this->travel(11)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame($items[3]->content_id, DisplayStream::query()->sole()->content_id);
    }

    #[Test]
    public function a_single_item_playlist_does_not_resend_the_same_frame(): void
    {
        $playlist = $this->playlist(['A' => 10]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);
        $this->settle();

        $this->travel(11)->seconds();

        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame(1, DisplayFrame::query()->count());
        $this->assertTrue(now()->addSeconds(10)->equalTo(DisplayStream::query()->sole()->item_ends_at));
    }

    #[Test]
    public function a_playlist_without_playable_items_cannot_be_shown_and_clears_the_panel_when_it_runs_dry(): void
    {
        $this->expectException(DisplayBroadcastException::class);

        try {
            app(DisplayBroadcaster::class)->showPlaylist($this->display, Playlist::factory()->create());
        } finally {
            $this->assertSame(0, DisplayStream::query()->count());
        }
    }

    #[Test]
    public function the_panel_is_cleared_when_every_item_becomes_unplayable(): void
    {
        $playlist = $this->playlist(['A' => 10, 'B' => 10]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);
        $this->settle();

        PlaylistItem::query()->update(['enabled' => false]);
        $this->travel(11)->seconds();

        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame('clear', $this->pendingFrame()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());
        $this->assertSame(DisplayEvent::Ended, DisplayEvent::query()->latest('id')->first()->type);
    }

    #[Test]
    public function deleting_the_current_content_moves_the_playlist_on(): void
    {
        $playlist = $this->playlist(['A' => 10, 'B' => 10]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist);
        $this->settle();
        $second = $playlist->items[1]->content_id;

        $playlist->items[0]->content->delete();

        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame($second, DisplayStream::query()->sole()->content_id);
        $this->assertSame('display', $this->pendingFrame()->payload['type']);
    }

    #[Test]
    public function a_dynamic_item_gets_its_own_refresh_interval(): void
    {
        $clock = Content::factory()->create(['name' => 'Horloge', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($clock, ContentType::Datetime, ['display' => 'time', 'time_format' => 'H:i:s']);
        $playlist = $this->playlist(['A' => 10]);
        PlaylistItem::factory()->for($playlist)->for($clock)->create(['order' => 2, 'duration_seconds' => 10, 'enabled' => true]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist->fresh());
        $this->assertNull(DisplayStream::query()->sole()->refresh_interval_seconds);
        $this->settle();

        $this->travel(11)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame($clock->id, DisplayStream::query()->sole()->content_id);
        $this->assertSame(1, DisplayStream::query()->sole()->refresh_interval_seconds);
    }

    #[Test]
    public function a_temporary_content_gives_the_panel_back_to_the_playlist(): void
    {
        $playlist = $this->playlist(['A' => 100, 'B' => 100]);
        $alert = $this->content('ALERTE');
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->showPlaylist($this->display, $playlist);
        $this->settle();
        $this->travel(101)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();
        $this->settle();
        $current = DisplayStream::query()->sole()->content_id;
        $this->assertSame($playlist->items[1]->content_id, $current);

        $broadcaster->show($this->display, $alert, 30);
        $stream = DisplayStream::query()->sole();
        $this->assertNull($stream->playlist_id);
        $this->assertSame($playlist->id, $stream->previous_playlist_id);
        $this->settle();

        $this->travel(31)->seconds();
        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());

        $stream = DisplayStream::query()->sole();
        $this->assertSame($playlist->id, $stream->playlist_id);
        $this->assertSame($current, $stream->content_id);
        $this->assertNull($stream->previous_playlist_id);
        $this->assertTrue(now()->addSeconds(100)->equalTo($stream->item_ends_at));
        $this->assertSame(DisplayEvent::Restored, DisplayEvent::query()->latest('id')->first()->type);
    }

    #[Test]
    public function a_temporary_playlist_ends_like_a_temporary_content(): void
    {
        $playlist = $this->playlist(['A' => 10, 'B' => 10]);
        app(DisplayBroadcaster::class)->showPlaylist($this->display, $playlist, 25);
        $this->settle();

        $this->travel(26)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame('clear', $this->pendingFrame()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());
    }

    #[Test]
    public function the_admin_plays_a_playlist_from_a_display_and_from_a_playlist(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $display = Display::factory()->for($user)->create();
        $playlist = $this->playlist(['A' => 10, 'B' => 10]);

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->callAction('playPlaylist', ['playlist_id' => $playlist->id, 'duration' => null])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame($playlist->id, DisplayStream::query()->where('display_id', $display->id)->sole()->playlist_id);

        DisplayStream::query()->delete();
        Livewire::test(ViewPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->callAction('playOnDisplays', ['display_ids' => [$display->id], 'duration' => 60]);

        $this->assertNotNull(DisplayStream::query()->where('display_id', $display->id)->sole()->expires_at);

        $playlist->update(['enabled' => false]);
        Livewire::test(ViewPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->assertActionHidden('playOnDisplays');
    }

    /**
     * @param  array<string, int>  $items  Content message => item duration in seconds.
     */
    private function playlist(array $items): Playlist
    {
        $playlist = Playlist::factory()->create(['enabled' => true]);
        $order = 1;

        foreach ($items as $message => $duration) {
            PlaylistItem::factory()->for($playlist)->for($this->content($message))->create([
                'order' => $order++,
                'duration_seconds' => $duration,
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

    /**
     * Pretend the panel received everything and the stream was sent.
     */
    private function settle(): void
    {
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        DisplayStream::query()->update(['last_refreshed_at' => now()]);
    }

    private function pendingFrame(): DisplayFrame
    {
        return DisplayFrame::query()->where('status', DisplayFrame::Pending)->latest('id')->firstOrFail();
    }

    /**
     * @return list<array{0: int, 1: int, 2: string}>
     */
    private function pixelsOf(int $contentId): array
    {
        return app(PanelPreview::class)->renderContent(Content::query()->findOrFail($contentId))->litPixels();
    }
}
