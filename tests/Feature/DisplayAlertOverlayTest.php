<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Support\AlertLevel;
use App\Support\Display\DisplayAlertOverlay;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Modules\ContentModuleSync;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayAlertOverlayTest extends TestCase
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
    public function an_alert_reaches_every_enabled_display_at_once_without_transition(): void
    {
        $other = Display::factory()->create();
        $off = Display::factory()->create(['enabled' => false]);
        $alert = Alert::factory()->create(['title' => 'PAIEMENT EN ECHEC']);

        $this->assertSame(2, app(DisplayAlertOverlay::class)->tick());

        foreach ([$this->display, $other] as $display) {
            $payload = DisplayFrame::query()->where('display_id', $display->id)->sole()->payload;
            $this->assertSame('display', $payload['type']);
            $this->assertSame('ALERT', $payload['mode']);
            $this->assertSame('PAIEMENT EN ECHEC', $payload['name']);
            $this->assertArrayNotHasKey('transition', $payload);
            $this->assertNotEmpty($payload['pixels']);
            $this->assertSame($alert->id, $display->fresh()->alert_id);
        }

        $this->assertSame(0, DisplayFrame::query()->where('display_id', $off->id)->count());
        $this->assertSame(DisplayHistory::Alert, DisplayHistory::query()->where('display_id', $this->display->id)->sole()->source);
        $this->assertSame(DisplayEvent::Alert, DisplayEvent::query()->where('display_id', $this->display->id)->sole()->type);
    }

    #[Test]
    public function the_same_alert_is_sent_only_once(): void
    {
        Alert::factory()->create();
        $overlay = app(DisplayAlertOverlay::class);

        $overlay->tick();

        $this->assertSame(0, $overlay->tick());
        $this->assertSame(1, DisplayFrame::query()->count());
    }

    #[Test]
    public function an_alert_takes_over_manual_sends_playlists_and_clears(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $this->settle();
        Alert::factory()->create();
        app(DisplayAlertOverlay::class)->tick();
        $this->settle();

        $broadcaster->show($this->display, $this->content('B'));
        $broadcaster->showPlaylist($this->display, $this->playlist(['C', 'D']));
        $broadcaster->stop($this->display);

        $this->assertSame(2, DisplayFrame::query()->count(), 'only the first content and the alert reached the panel');
        $this->assertSame(0, DisplayFrame::query()->where('status', DisplayFrame::Pending)->count());
    }

    #[Test]
    public function the_regular_streams_stand_still_while_an_alert_is_shown(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->showPlaylist($this->display, $this->playlist(['A', 'B']));
        Alert::factory()->create();
        app(DisplayAlertOverlay::class)->tick();
        $this->settle();
        $itemId = DisplayStream::query()->sole()->playlist_item_id;

        $this->travel(30)->seconds();

        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame($itemId, DisplayStream::query()->sole()->playlist_item_id);
        $this->assertSame(0, DisplayFrame::query()->where('status', DisplayFrame::Pending)->count());
    }

    #[Test]
    public function the_normal_display_comes_back_with_a_fade_once_the_alert_is_resolved(): void
    {
        $content = $this->content('A');
        $original = app(DisplayBroadcaster::class)->show($this->display, $content);
        $this->settle();
        $alert = Alert::factory()->create();
        $overlay = app(DisplayAlertOverlay::class);
        $overlay->tick();
        $this->settle();

        $alert->resolve();
        $this->assertSame(1, $overlay->tick());

        $frame = DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole();
        $this->assertSame('DISPLAY', $frame->payload['mode']);
        $this->assertSame($original['pixels'], $frame->payload['pixels']);
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], $frame->payload['transition']);
        $this->assertNull($this->display->fresh()->alert_id);
        $this->assertSame(0, $overlay->tick());
    }

    #[Test]
    public function the_normal_display_comes_back_when_the_alert_is_deleted_from_the_database(): void
    {
        $original = app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        $this->settle();
        $alert = Alert::factory()->create();
        $overlay = app(DisplayAlertOverlay::class);
        $overlay->tick();
        $this->settle();

        $alert->delete();

        $this->assertSame(1, $overlay->tick());

        $frame = DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole();
        $this->assertSame('DISPLAY', $frame->payload['mode']);
        $this->assertSame($original['pixels'], $frame->payload['pixels']);
        $this->assertNull($this->display->fresh()->alert_id);
        $this->assertNull($this->display->fresh()->alert_signature);
        $this->assertSame(0, $overlay->tick());
    }

    #[Test]
    public function the_content_chosen_during_the_alert_is_what_comes_back(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'));
        $alert = Alert::factory()->create();
        app(DisplayAlertOverlay::class)->tick();
        $this->settle();

        $second = $this->content('B');
        $broadcaster->show($this->display, $second);
        $alert->resolve();
        app(DisplayAlertOverlay::class)->tick();

        $frame = DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole();
        $this->assertSame('Texte B', $frame->payload['name']);
    }

    #[Test]
    public function a_pending_alert_frame_is_replaced_when_the_alert_ends_before_the_panel_got_it(): void
    {
        app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        $this->settle();
        $alert = Alert::factory()->create();
        app(DisplayAlertOverlay::class)->tick();

        $alert->resolve();
        app(DisplayAlertOverlay::class)->tick();

        $pending = DisplayFrame::query()->where('status', DisplayFrame::Pending)->get();
        $this->assertCount(1, $pending);
        $this->assertSame('DISPLAY', $pending->first()->payload['mode']);
    }

    #[Test]
    public function a_panel_with_nothing_to_go_back_to_is_cleared(): void
    {
        $alert = Alert::factory()->create();
        app(DisplayAlertOverlay::class)->tick();
        $this->settle();

        $alert->resolve();
        app(DisplayAlertOverlay::class)->tick();

        $payload = DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload;
        $this->assertSame('clear', $payload['type']);
        $this->assertSame('fade', $payload['transition']['type']);
    }

    #[Test]
    public function the_most_severe_alert_wins_then_the_most_recent_and_the_next_one_shows_when_it_ends(): void
    {
        $overlay = app(DisplayAlertOverlay::class);
        $warning = Alert::factory()->create(['level' => AlertLevel::Warning, 'title' => 'WARNING', 'occurred_at' => now()]);
        $overlay->tick();
        $this->assertSame('WARNING', $this->lastAlertName());

        $critical = Alert::factory()->create(['level' => AlertLevel::Critical, 'title' => 'CRITICAL', 'occurred_at' => now()->subHour()]);
        $overlay->tick();
        $this->assertSame('CRITICAL', $this->lastAlertName());

        Alert::factory()->create(['level' => AlertLevel::Info, 'title' => 'INFO']);
        $overlay->tick();
        $this->assertSame('CRITICAL', $this->lastAlertName());

        $critical->resolve();
        $overlay->tick();
        $this->assertSame('WARNING', $this->lastAlertName());

        $warning->resolve();
        $overlay->tick();
        $this->assertSame('INFO', $this->lastAlertName());
    }

    #[Test]
    public function an_alert_raised_again_with_other_text_is_sent_again(): void
    {
        $overlay = app(DisplayAlertOverlay::class);
        $alert = Alert::factory()->create(['title' => 'ONE']);
        $overlay->tick();

        $this->travel(5)->seconds();
        $alert->update(['title' => 'TWO']);

        $this->assertSame(1, $overlay->tick());
        $this->assertSame('TWO', $this->lastAlertName());
    }

    #[Test]
    public function an_alert_posted_again_by_its_sender_unchanged_does_not_start_over(): void
    {
        $sender = AuthorizedSender::factory()->allowing([SenderAbility::Alerts])->create();
        $token = $sender->generateToken();
        $overlay = app(DisplayAlertOverlay::class);
        $body = ['external_id' => 'db-down', 'level' => 'critical', 'title' => 'BASE HS'];

        $this->withToken($token)->postJson('/api/alerts', $body)->assertCreated();
        $overlay->tick();

        $this->travel(5)->seconds();
        $this->withToken($token)->postJson('/api/alerts', $body)->assertOk();

        $this->assertSame(0, $overlay->tick());
        $this->assertSame(1, DisplayFrame::query()->count());
        $this->assertSame(1, DisplayEvent::query()->where('type', DisplayEvent::Alert)->count());
        $this->assertSame(1, DisplayHistory::query()->where('source', DisplayHistory::Alert)->count());

        $this->withToken($token)->postJson('/api/alerts', ['title' => 'BASE TRES HS'] + $body)->assertOk();

        $this->assertSame(1, $overlay->tick());
        $this->assertSame('BASE TRES HS', $this->lastAlertName());
    }

    #[Test]
    public function a_panel_that_reconnects_gets_the_alert_and_not_the_regular_display(): void
    {
        app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        Alert::factory()->create(['title' => 'URGENT']);
        $overlay = app(DisplayAlertOverlay::class);
        $overlay->tick();
        $this->settle();

        $this->assertTrue($overlay->resend($this->display->id));
        $this->assertSame('URGENT', $this->lastAlertName());
        $this->assertFalse($overlay->resend(Display::factory()->create()->id));
    }

    #[Test]
    public function a_temporary_display_that_expired_during_the_alert_is_not_shown_again(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($this->display, $this->content('A'), 10);
        $alert = Alert::factory()->create();
        app(DisplayAlertOverlay::class)->tick();
        $this->settle();

        $this->travel(60)->seconds();
        $alert->resolve();
        app(DisplayAlertOverlay::class)->tick();

        $this->assertSame('clear', DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());
    }

    #[Test]
    public function the_api_raises_and_resolves_an_alert_on_the_panel_end_to_end(): void
    {
        $sender = AuthorizedSender::factory()->allowing([SenderAbility::Alerts])->create();
        $token = $sender->generateToken();
        app(DisplayBroadcaster::class)->show($this->display, $this->content('A'));
        $this->settle();
        $overlay = app(DisplayAlertOverlay::class);

        $this->withToken($token)->postJson('/api/alerts', [
            'external_id' => 'db-down', 'level' => 'critical', 'title' => 'BASE HS',
        ])->assertCreated();
        $overlay->tick();
        $this->assertSame('BASE HS', $this->lastAlertName());
        $this->settle();

        $this->withToken($token)->postJson('/api/alerts/db-down/resolve')->assertOk();
        $overlay->tick();

        $this->assertSame('DISPLAY', DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload['mode']);
    }

    private function lastAlertName(): string
    {
        $payload = DisplayFrame::query()->where('display_id', $this->display->id)->latest('id')->firstOrFail()->payload;
        $this->assertSame('ALERT', $payload['mode']);

        return $payload['name'];
    }

    private function settle(): void
    {
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        DisplayStream::query()->update(['last_refreshed_at' => now()]);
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
