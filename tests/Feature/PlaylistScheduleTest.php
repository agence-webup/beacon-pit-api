<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayPlaylist;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Display\PlaylistAssignments;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlaylistScheduleTest extends TestCase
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
    public function an_assigned_playlist_starts_by_itself_on_a_free_display(): void
    {
        $playlist = $this->playlist('Accueil');
        $assignment = $this->assign($playlist);

        $this->assertSame(1, $this->tick());

        $stream = DisplayStream::query()->sole();
        $this->assertSame(DisplayStream::Scheduled, $stream->source);
        $this->assertSame($playlist->id, $stream->playlist_id);
        $this->assertSame($assignment->id, $stream->display_playlist_id);
        $this->assertNull($stream->expires_at);
        $this->assertSame('display', DisplayFrame::query()->sole()->payload['type']);
        $this->assertSame('Playlist programmée', DisplayEvent::query()->sole()->message);

        $this->assertSame(0, $this->tick(), 'already running: nothing to send again');
        $this->assertSame(1, DisplayFrame::query()->count());
    }

    #[Test]
    public function only_assignments_valid_right_now_apply(): void
    {
        $this->assign($this->playlist('Future'), startsAt: now()->addHour());
        $this->assign($this->playlist('Passée'), endsAt: now()->subMinute());
        $this->assign($this->playlist('Désactivée'), enabled: false);
        $disabledPlaylist = $this->playlist('Playlist off');
        $disabledPlaylist->update(['enabled' => false]);
        $this->assign($disabledPlaylist);
        $this->assign(Playlist::factory()->create(['name' => 'Vide']));

        $this->assertNull(app(PlaylistAssignments::class)->activeFor($this->display));
        $this->assertSame(0, $this->tick());
        $this->assertSame(0, DisplayStream::query()->count());
    }

    #[Test]
    public function the_highest_priority_wins_and_the_most_recent_breaks_a_tie(): void
    {
        $low = $this->assign($this->playlist('Basse'), priority: 1);
        $high = $this->assign($this->playlist('Haute'), priority: 5);
        $assignments = app(PlaylistAssignments::class);

        $this->assertSame($high->id, $assignments->activeFor($this->display)->id);

        $tie = $this->assign($this->playlist('Égalité'), priority: 5);

        $this->assertSame($tie->id, $assignments->activeFor($this->display)->id);
        $this->assertNotSame($low->id, $assignments->activeFor($this->display)->id);
    }

    #[Test]
    public function the_schedule_switches_when_a_range_starts_and_when_it_ends(): void
    {
        $base = $this->playlist('Base');
        $baseAssignment = $this->assign($base, priority: 0);
        $promo = $this->playlist('Promo');
        $this->assign($promo, priority: 10, startsAt: now()->addMinutes(10), endsAt: now()->addMinutes(20));

        $this->tick();
        $this->assertSame($base->id, DisplayStream::query()->sole()->playlist_id);

        $this->travel(11)->minutes();
        $this->assertSame(1, $this->tick());
        $this->assertSame($promo->id, DisplayStream::query()->sole()->playlist_id);

        $this->travel(10)->minutes();
        $this->assertSame(1, $this->tick());
        $stream = DisplayStream::query()->sole();
        $this->assertSame($base->id, $stream->playlist_id);
        $this->assertSame($baseAssignment->id, $stream->display_playlist_id);
    }

    #[Test]
    public function the_panel_is_cleared_when_the_last_range_ends(): void
    {
        $this->assign($this->playlist('Soirée'), endsAt: now()->addMinutes(5));
        $this->tick();
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $this->travel(6)->minutes();
        $this->tick();

        $this->assertSame('clear', DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());
        $this->assertSame(DisplayEvent::Ended, DisplayEvent::query()->latest('id')->first()->type);
    }

    #[Test]
    public function a_manual_display_is_never_replaced_by_the_schedule(): void
    {
        $this->assign($this->playlist('Programmée'));
        $manual = $this->content('MANUEL');
        app(DisplayBroadcaster::class)->show($this->display, $manual);

        $this->assertSame(0, $this->tick());
        $this->travel(1)->hour();
        $this->assertSame(0, $this->tick());

        $stream = DisplayStream::query()->sole();
        $this->assertSame(DisplayStream::Manual, $stream->source);
        $this->assertSame($manual->id, $stream->content_id);
    }

    #[Test]
    public function a_manual_display_over_a_running_schedule_replaces_it(): void
    {
        $this->assign($this->playlist('Programmée'));
        $this->tick();

        app(DisplayBroadcaster::class)->show($this->display, $this->content('MANUEL'));

        $this->assertSame(DisplayStream::Manual, DisplayStream::query()->sole()->source);
        $this->assertSame(0, $this->tick());
    }

    #[Test]
    public function the_schedule_resumes_after_a_temporary_display_without_blanking_the_panel(): void
    {
        $playlist = $this->playlist('Programmée');
        $this->assign($playlist);
        $this->tick();
        app(DisplayBroadcaster::class)->show($this->display, $this->content('ALERTE'), 30);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        $this->assertNull(DisplayStream::query()->sole()->previous_content_id);

        $this->travel(31)->seconds();
        $this->tick();

        $stream = DisplayStream::query()->sole();
        $this->assertSame(DisplayStream::Scheduled, $stream->source);
        $this->assertSame($playlist->id, $stream->playlist_id);
        $types = DisplayFrame::query()->where('status', DisplayFrame::Pending)->get()->pluck('payload.type')->all();
        $this->assertSame(['display'], $types, 'no clear between the alert and the playlist');
    }

    #[Test]
    public function stopping_a_manual_display_brings_the_schedule_back(): void
    {
        $playlist = $this->playlist('Programmée');
        $this->assign($playlist);
        app(DisplayBroadcaster::class)->show($this->display, $this->content('MANUEL'));
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        app(DisplayBroadcaster::class)->stop($this->display);

        $this->assertSame(0, DisplayFrame::query()->where('status', DisplayFrame::Pending)->count(), 'no blank frame');
        $this->tick();
        $this->assertSame($playlist->id, DisplayStream::query()->sole()->playlist_id);
    }

    #[Test]
    public function stopping_without_a_schedule_blanks_the_panel(): void
    {
        app(DisplayBroadcaster::class)->show($this->display, $this->content('MANUEL'));
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        app(DisplayBroadcaster::class)->stop($this->display);

        $this->assertSame('clear', DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload['type']);
    }

    #[Test]
    public function deleting_the_assignment_stops_the_scheduled_playlist(): void
    {
        $assignment = $this->assign($this->playlist('Programmée'));
        $this->tick();
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $assignment->delete();
        $this->tick();

        $this->assertSame(0, DisplayStream::query()->count());
        $this->assertSame('clear', DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload['type']);
    }

    #[Test]
    public function the_refresher_runs_the_schedule(): void
    {
        $this->assign($this->playlist('Programmée'));

        app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame(DisplayStream::Scheduled, DisplayStream::query()->sole()->source);
    }

    #[Test]
    public function a_disabled_display_is_ignored(): void
    {
        $this->display->update(['enabled' => false]);
        $this->assign($this->playlist('Programmée'));

        $this->assertSame(0, $this->tick());
    }

    private function tick(): int
    {
        return app(DisplayStreamRefresher::class)->refreshDue();
    }

    private function assign(Playlist $playlist, int $priority = 0, ?Carbon $startsAt = null, ?Carbon $endsAt = null, bool $enabled = true): DisplayPlaylist
    {
        return DisplayPlaylist::query()->create([
            'display_id' => $this->display->id,
            'playlist_id' => $playlist->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'priority' => $priority,
            'enabled' => $enabled,
        ]);
    }

    private function playlist(string $name): Playlist
    {
        $playlist = Playlist::factory()->create(['name' => $name, 'enabled' => true]);
        PlaylistItem::factory()->for($playlist)->for($this->content("{$name} A"))->create(['order' => 1, 'duration_seconds' => 600, 'enabled' => true]);

        return $playlist;
    }

    private function content(string $message): Content
    {
        $content = Content::factory()->create(['name' => "Texte {$message}", 'enabled' => true]);

        return app(ContentModuleSync::class)->sync($content, 'text', ['message' => strtoupper($message)]);
    }
}
