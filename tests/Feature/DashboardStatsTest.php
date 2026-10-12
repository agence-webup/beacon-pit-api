<?php

namespace Tests\Feature;

use App\Filament\Widgets\DisplaysStatusTable;
use App\Filament\Widgets\OfflineDisplaysAlert;
use App\Filament\Widgets\PanelStatsOverview;
use App\Filament\Widgets\RecentActivityTable;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayEventLog;
use App\Support\Display\DisplayFrameReceipt;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Modules\ContentModuleSync;
use Filament\Widgets\AccountWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    #[Test]
    public function the_dashboard_renders_the_stat_tiles(): void
    {
        $this->get('/admin')->assertOk()->assertSeeLivewire(PanelStatsOverview::class);
    }

    #[Test]
    public function a_display_is_online_only_while_it_keeps_being_seen(): void
    {
        config(['display.websocket.ping_interval' => 30]);
        $recent = Display::factory()->for($this->user)->create(['last_seen_at' => now()->subSeconds(60)]);
        $stale = Display::factory()->for($this->user)->create(['last_seen_at' => now()->subMinutes(10)]);
        $never = Display::factory()->for($this->user)->create(['last_seen_at' => null]);
        $disabled = Display::factory()->for($this->user)->create(['last_seen_at' => now(), 'enabled' => false]);

        $this->assertTrue($recent->isOnline());
        $this->assertFalse($stale->isOnline());
        $this->assertFalse($never->isOnline());
        $this->assertFalse($disabled->isOnline());
        $this->assertSame([$recent->id], Display::query()->online()->pluck('id')->all());
    }

    #[Test]
    public function the_tiles_summarise_displays_contents_playlists_and_frames(): void
    {
        $online = Display::factory()->for($this->user)->create(['last_seen_at' => now()]);
        Display::factory()->for($this->user)->create(['last_seen_at' => null]);
        $foreign = Display::factory()->create(['last_seen_at' => now()]);
        $content = Content::factory()->create(['name' => 'Horloge', 'enabled' => true]);
        Content::factory()->create(['enabled' => false]);
        Playlist::factory()->count(3)->create();
        DisplayStream::query()->create(['display_id' => $online->id, 'content_id' => $content->id]);

        foreach ([DisplayFrame::Acknowledged, DisplayFrame::Sent, DisplayFrame::Rejected] as $status) {
            $this->frame($online, $status);
        }
        $this->frame($foreign, DisplayFrame::Sent);

        Livewire::test(PanelStatsOverview::class)
            ->assertSee('1 / 2')
            ->assertSee('1 hors ligne')
            ->assertSee('Horloge')
            ->assertSee('1 désactivé(s)')
            ->assertSee('1 refusée(s) par un panneau');
    }

    #[Test]
    public function without_any_content_the_tile_leads_to_creating_one(): void
    {
        Livewire::test(PanelStatsOverview::class)
            ->assertSee('Aucun contenu : créez-en un pour diffuser')
            ->assertDontSee('Tous activés');
    }

    #[Test]
    public function the_account_card_is_replaced_by_the_connection_banner(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(OfflineDisplaysAlert::class)
            ->assertDontSeeLivewire(AccountWidget::class);
    }

    #[Test]
    public function the_banner_reports_offline_displays_and_ignores_disabled_ones(): void
    {
        Display::factory()->for($this->user)->create(['name' => 'Hall', 'last_seen_at' => now()]);

        // Nothing to report: the stat tiles already say every panel is online.
        Livewire::test(OfflineDisplaysAlert::class)->assertDontSee('hors ligne')->assertDontSee('Hall');

        Display::factory()->for($this->user)->create(['name' => 'Cuisine', 'identifier' => 'cuisine', 'last_seen_at' => null]);
        Display::factory()->for($this->user)->create(['name' => 'Archive', 'enabled' => false, 'last_seen_at' => null]);

        Livewire::test(OfflineDisplaysAlert::class)
            ->assertSee('1 panneau est hors ligne')
            ->assertSee('Cuisine')
            ->assertSee('jamais connecté')
            ->assertDontSee('Archive');
    }

    #[Test]
    public function the_status_table_shows_state_and_content_and_can_broadcast(): void
    {
        $display = Display::factory()->for($this->user)->create(['name' => 'Hall', 'last_seen_at' => now()]);
        $shared = Display::factory()->create(['name' => 'Panneau d’un collègue']);
        $content = Content::factory()->create(['name' => 'Horloge', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($content, 'text', ['message' => 'BONJOUR']);

        Livewire::test(DisplaysStatusTable::class)
            ->assertCanSeeTableRecords([$display, $shared])
            ->assertSee('En ligne')
            ->assertSee('Rien')
            ->assertDontSeeHtml('viewBox="0 0 64 32"')
            ->callTableAction('showContent', $display, ['content_id' => $content->id, 'duration' => null]);

        // The screen column shows the image just sent.
        Livewire::test(DisplaysStatusTable::class)->assertSee('Horloge')->assertSeeHtml('viewBox="0 0 64 32"');

        Livewire::test(DisplaysStatusTable::class)->callTableAction('stopDisplay', $display);

        $this->assertSame(0, DisplayStream::query()->count());
        Livewire::test(DisplaysStatusTable::class)->assertDontSeeHtml('viewBox="0 0 64 32"');
    }

    #[Test]
    public function the_activity_feed_lists_changes_and_errors_but_not_clock_refreshes(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01 10:00:00'));
        $display = Display::factory()->for($this->user)->create(['name' => 'Hall']);
        $clock = Content::factory()->create(['name' => 'Horloge', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($clock, ContentType::Datetime, ['display' => 'time', 'time_format' => 'H:i:s']);
        $alert = Content::factory()->create(['name' => 'Alerte', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($alert, 'text', ['message' => 'ALERTE']);

        $this->artisan('display:send', ['identifier' => $display->identifier, 'content' => (string) $clock->id])->assertSuccessful();
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        for ($i = 0; $i < 5; $i++) {
            DisplayStream::query()->update(['last_refreshed_at' => now()]);
            $this->travel(1)->seconds();
            app(DisplayStreamRefresher::class)->refreshDue();
            DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        }

        $this->artisan('display:send', ['identifier' => $display->identifier, 'content' => (string) $alert->id, '--duration' => 5])->assertSuccessful();
        $this->travel(6)->seconds();
        app(DisplayStreamRefresher::class)->refreshDue();

        app(DisplayFrameReceipt::class)->rejected($display, ['protocol_version' => 1, 'message' => 'Invalid pixel color']);

        $this->assertSame(
            [DisplayEvent::Shown, DisplayEvent::Shown, DisplayEvent::Restored, DisplayEvent::Error],
            DisplayEvent::query()->orderBy('id')->pluck('type')->all(),
        );
        $this->assertGreaterThan(5, DisplayFrame::query()->count());

        Livewire::test(RecentActivityTable::class)
            ->assertSee('Diffusion')
            ->assertSee('Retour au contenu')
            ->assertSee('Alerte')
            ->assertSee('Invalid pixel color');
    }

    #[Test]
    public function the_feed_records_stops_removed_contents_and_shows_every_display(): void
    {
        $display = Display::factory()->for($this->user)->create();
        $colleague = Display::factory()->create();
        $content = Content::factory()->create(['name' => 'Texte', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($content, 'text', ['message' => 'BONJOUR']);
        app(DisplayEventLog::class)->record($colleague->id, DisplayEvent::Error, null, 'Erreur sur le panneau d’un collègue');

        app(DisplayBroadcaster::class)->show($display, $content);
        $content->fresh()->update(['enabled' => false]);
        app(DisplayStreamRefresher::class)->refreshDue();
        app(DisplayBroadcaster::class)->stop($display);

        $this->assertSame(
            [DisplayEvent::Shown, DisplayEvent::Removed, DisplayEvent::Stopped],
            DisplayEvent::query()->where('display_id', $display->id)->orderBy('id')->pluck('type')->all(),
        );

        Livewire::test(RecentActivityTable::class)
            ->assertSee('Contenu désactivé')
            ->assertSee('Erreur sur le panneau d’un collègue');
    }

    private function frame(Display $display, string $status): DisplayFrame
    {
        return DisplayFrame::query()->create([
            'display_id' => $display->id,
            'frame_id' => (string) Str::uuid(),
            'payload' => ['type' => 'display'],
            'status' => $status,
        ]);
    }
}
