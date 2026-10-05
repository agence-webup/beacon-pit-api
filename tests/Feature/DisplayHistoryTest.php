<?php

namespace Tests\Feature;

use App\Filament\Resources\DisplayHistories\Pages\ListDisplayHistories;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Models\DisplaySnapshot;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayBroadcastException;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Display $display;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-01 10:00:00', 'Europe/Paris'));
        $this->user = User::factory()->create();
        $this->display = Display::factory()->for($this->user)->create();
    }

    #[Test]
    public function a_manual_send_is_kept_with_its_exact_image(): void
    {
        $content = $this->content('A');

        $payload = app(DisplayBroadcaster::class)->show($this->display, $content);

        $entry = DisplayHistory::query()->sole();
        $this->assertSame($this->display->id, $entry->display_id);
        $this->assertSame($content->id, $entry->content_id);
        $this->assertSame('Texte A', $entry->content_name);
        $this->assertSame(DisplayHistory::Manual, $entry->source);
        $this->assertSame('DISPLAY', $entry->mode);
        $this->assertSame($payload['pixels'], $entry->snapshot->pixels);
    }

    #[Test]
    public function the_same_image_is_stored_only_once(): void
    {
        $content = $this->content('A');
        $broadcaster = app(DisplayBroadcaster::class);

        $broadcaster->show($this->display, $content);
        $broadcaster->show($this->display, $content);

        $this->assertSame(2, DisplayHistory::query()->count());
        $this->assertSame(1, DisplaySnapshot::query()->count());
    }

    #[Test]
    public function clears_brightness_and_refreshes_of_the_same_content_are_not_history(): void
    {
        $content = $this->content('A');
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $content);

        app(ContentModuleSync::class)->sync($content, 'text', ['message' => 'B']);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        DisplayStream::query()->update(['needs_refresh' => true]);
        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());
        $broadcaster->stop($this->display);

        $this->assertSame(1, DisplayHistory::query()->count());
    }

    #[Test]
    public function each_playlist_item_and_the_return_after_a_temporary_display_are_recorded_with_their_origin(): void
    {
        $playlist = $this->playlist(['A', 'B']);
        $broadcaster = app(DisplayBroadcaster::class);
        $refresher = app(DisplayStreamRefresher::class);

        $broadcaster->showPlaylist($this->display, $playlist);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        DisplayStream::query()->update(['last_refreshed_at' => now()]);
        $this->travel(11)->seconds();
        $refresher->refreshDue();

        $this->assertSame(
            [DisplayHistory::Manual, DisplayHistory::Playlist],
            DisplayHistory::query()->orderBy('id')->pluck('source')->all(),
        );
        $this->assertSame($playlist->name, DisplayHistory::query()->latest('id')->first()->playlist_name);

        $broadcaster->show($this->display, $this->content('C'), 10);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        $this->travel(11)->seconds();
        $refresher->refreshDue();

        $this->assertSame(DisplayHistory::Restored, DisplayHistory::query()->latest('id')->first()->source);
    }

    #[Test]
    public function replaying_sends_the_same_image_again_with_a_new_id_and_the_default_fade(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $original = $broadcaster->show($this->display, $this->content('A'));
        $entry = DisplayHistory::query()->sole();
        $other = Display::factory()->for($this->user)->create();

        $payload = $broadcaster->replay($other, $entry);

        $this->assertNotSame($original['id'], $payload['id']);
        $this->assertSame($original['pixels'], $payload['pixels']);
        $this->assertSame($original['name'], $payload['name']);
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], $payload['transition']);
        $this->assertSame($payload['id'], DisplayFrame::query()->where('display_id', $other->id)->sole()->frame_id);
        $this->assertSame(DisplayHistory::Replay, DisplayHistory::query()->latest('id')->first()->source);
        $this->assertSame(1, DisplaySnapshot::query()->count());
    }

    #[Test]
    public function a_replayed_image_stays_as_it_was_even_if_the_content_changes_or_disappears(): void
    {
        $content = $this->content('A');
        $broadcaster = app(DisplayBroadcaster::class);
        $original = $broadcaster->show($this->display, $content);
        $entry = DisplayHistory::query()->sole();
        $broadcaster->replay($this->display, $entry);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $stream = DisplayStream::query()->sole();
        $this->assertNull($stream->content_id);
        $this->assertNotNull($stream->display_history_id);

        app(ContentModuleSync::class)->sync($content, 'text', ['message' => 'B']);
        $content->delete();
        $this->travel(5)->minutes();

        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame(1, DisplayStream::query()->count());

        app(DisplayStreamRefresher::class)->resend($this->display->id);
        $this->assertSame($original['pixels'], DisplayFrame::query()->where('status', DisplayFrame::Pending)->latest('id')->firstOrFail()->payload['pixels']);
    }

    #[Test]
    public function a_temporary_replay_gives_the_panel_back_to_what_it_covered(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $a = $this->content('A');
        $broadcaster->show($this->display, $a);
        $entry = DisplayHistory::query()->sole();
        $broadcaster->show($this->display, $this->content('B'));
        $broadcaster->replay($this->display, $entry, 10);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $this->travel(11)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame('Texte B', DisplayStream::query()->sole()->content->name);
        $this->assertNull(DisplayStream::query()->sole()->display_history_id);
    }

    #[Test]
    public function a_temporary_display_over_a_replay_gives_the_panel_back_to_that_replay(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $original = $broadcaster->show($this->display, $this->content('A'));
        $broadcaster->replay($this->display, DisplayHistory::query()->sole());
        $replayId = DisplayStream::query()->sole()->display_history_id;
        $broadcaster->show($this->display, $this->content('B'), 10);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $stream = DisplayStream::query()->sole();
        $this->assertSame($replayId, $stream->previous_history_id);

        $this->travel(11)->seconds();
        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());

        $stream = DisplayStream::query()->sole();
        $this->assertSame($replayId, $stream->display_history_id);
        $this->assertNull($stream->content_id);
        $this->assertNull($stream->previous_history_id);
        $frame = DisplayFrame::query()->where('status', DisplayFrame::Pending)->latest('id')->firstOrFail();
        $this->assertSame('display', $frame->payload['type']);
        $this->assertSame($original['pixels'], $frame->payload['pixels']);
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], $frame->payload['transition']);
    }

    #[Test]
    public function stacked_temporary_displays_still_end_on_the_replay(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $broadcaster->replay($this->display, DisplayHistory::query()->sole());
        $replayId = DisplayStream::query()->sole()->display_history_id;
        $broadcaster->show($this->display, $this->content('B'), 30);
        $broadcaster->show($this->display, $this->content('C'), 10);

        $this->assertSame($replayId, DisplayStream::query()->sole()->previous_history_id);

        $this->travel(31)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame($replayId, DisplayStream::query()->sole()->display_history_id);
    }

    #[Test]
    public function a_replay_covered_by_a_temporary_display_is_not_pruned(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $broadcaster->replay($this->display, DisplayHistory::query()->sole());
        $replayId = DisplayStream::query()->sole()->display_history_id;
        $broadcaster->show($this->display, $this->content('B'), 60);
        DisplayHistory::query()->update(['created_at' => now()->subDays(91)]);

        $this->artisan('model:prune', ['--model' => [DisplayHistory::class]])->assertSuccessful();

        $this->assertTrue(DisplayHistory::query()->whereKey($replayId)->exists());
    }

    #[Test]
    public function an_alert_replays_without_transition(): void
    {
        $alert = Content::factory()->create(['enabled' => true, 'content_type' => ContentType::Alert]);
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $alert);

        $payload = $broadcaster->replay($this->display, DisplayHistory::query()->sole());

        $this->assertSame('ALERT', $payload['mode']);
        $this->assertArrayNotHasKey('transition', $payload);
    }

    #[Test]
    public function a_disabled_display_refuses_a_replay(): void
    {
        app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        $off = Display::factory()->for($this->user)->create(['enabled' => false]);

        $this->expectException(DisplayBroadcastException::class);

        app(DisplayBroadcaster::class)->replay($off, DisplayHistory::query()->sole());
    }

    #[Test]
    public function old_entries_are_pruned_but_not_the_one_a_panel_is_still_showing(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $broadcaster->show($this->display, $this->content('B'));
        $second = DisplayHistory::query()->latest('id')->first();
        $broadcaster->replay($this->display, $second);
        DisplayHistory::query()->update(['created_at' => now()->subDays(91)]);

        $this->artisan('model:prune', ['--model' => [DisplayHistory::class, DisplaySnapshot::class]])->assertSuccessful();

        $remaining = DisplayHistory::query()->get();
        $this->assertCount(1, $remaining);
        $this->assertSame(DisplayStream::query()->sole()->display_history_id, $remaining->first()->id);
        $this->assertSame(1, DisplaySnapshot::query()->count());
    }

    #[Test]
    public function the_history_page_lists_only_the_entries_of_my_displays(): void
    {
        $this->actingAs($this->user);
        $mine = $this->display;
        $foreign = Display::factory()->create();
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($mine, $this->content('A'));
        $broadcaster->show($foreign, $this->content('B'));

        Livewire::test(ListDisplayHistories::class)
            ->assertCanSeeTableRecords(DisplayHistory::query()->where('display_id', $mine->id)->get())
            ->assertCanNotSeeTableRecords(DisplayHistory::query()->where('display_id', $foreign->id)->get());
    }

    #[Test]
    public function the_replay_action_offers_the_original_display_and_replays_on_the_chosen_ones(): void
    {
        $this->actingAs($this->user);
        $other = Display::factory()->for($this->user)->create();
        app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        $entry = DisplayHistory::query()->sole();

        Livewire::test(ListDisplayHistories::class)
            ->mountTableAction('replay', $entry)
            ->assertTableActionDataSet(['display_ids' => [$this->display->id]])
            ->setTableActionData(['display_ids' => [$other->id], 'duration' => null])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified();

        $this->assertSame(1, DisplayFrame::query()->where('display_id', $other->id)->count());
        $this->assertSame($other->id, DisplayStream::query()->where('display_id', $other->id)->sole()->display_id);
    }

    private function content(string $message): Content
    {
        $content = Content::factory()->create(['name' => "Texte {$message}", 'enabled' => true]);

        return app(ContentModuleSync::class)->sync($content, 'text', ['message' => $message]);
    }

    /**
     * @param  list<string>  $messages
     */
    private function playlist(array $messages): Playlist
    {
        $playlist = Playlist::factory()->create(['enabled' => true]);

        foreach ($messages as $order => $message) {
            PlaylistItem::factory()->for($playlist)->for($this->content($message))->create([
                'order' => $order + 1,
                'duration_seconds' => 10,
                'enabled' => true,
            ]);
        }

        return $playlist->load('items.content');
    }
}
