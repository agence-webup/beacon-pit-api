<?php

namespace Tests\Feature;

use App\Filament\Resources\DisplayEvents\DisplayEventResource;
use App\Filament\Resources\DisplayEvents\Pages\ListDisplayEvents;
use App\Filament\Resources\DisplayHistories\DisplayHistoryResource;
use App\Filament\Resources\DisplayHistories\Pages\ListDisplayHistories;
use App\Filament\Widgets\RecentActivityTable;
use App\Models\Alert;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayHistory;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Display\DisplayAlertOverlay;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Modules\ContentModuleSync;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayEventJournalTest extends TestCase
{
    use RefreshDatabase;

    private Display $a;

    private Display $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        [$this->a, $this->b] = [Display::factory()->create(['name' => 'Entrée']), Display::factory()->create(['name' => 'Salon'])];
    }

    private function event(Display $display, string $type, array $override = []): DisplayEvent
    {
        $event = DisplayEvent::query()->create(array_merge([
            'display_id' => $display->id, 'type' => $type, 'content_name' => 'Horloge', 'message' => null, 'created_at' => now(),
        ], $override));

        return $event;
    }

    #[Test]
    public function every_user_reaches_the_journal_from_the_menu(): void
    {
        $this->get('/admin')->assertSee('Journal des diffusions')->assertSee('/admin/display-events');
        $this->get('/admin/display-events')->assertOk()->assertSee('Journal des diffusions');
    }

    #[Test]
    public function it_lists_the_events_of_every_display_newest_first_and_is_read_only(): void
    {
        $old = $this->event($this->a, DisplayEvent::Shown, ['created_at' => now()->subHour()]);
        $new = $this->event($this->b, DisplayEvent::Error, ['message' => 'Pixel hors écran']);

        Livewire::test(ListDisplayEvents::class)
            ->assertCanSeeTableRecords([$new, $old], inOrder: true)
            ->assertSee('Pixel hors écran')
            ->assertSee('Erreur');

        $this->assertFalse(DisplayEventResource::canCreate());
    }

    #[Test]
    public function it_filters_by_display_type_and_period(): void
    {
        $shown = $this->event($this->a, DisplayEvent::Shown);
        $error = $this->event($this->b, DisplayEvent::Error);
        $oldAlert = $this->event($this->a, DisplayEvent::Alert, ['created_at' => now()->subDays(10)]);

        Livewire::test(ListDisplayEvents::class)
            ->filterTable('display_id', $this->b->id)
            ->assertCanSeeTableRecords([$error])->assertCanNotSeeTableRecords([$shown, $oldAlert])
            ->removeTableFilter('display_id')
            ->filterTable('type', [DisplayEvent::Alert, DisplayEvent::Error])
            ->assertCanSeeTableRecords([$error, $oldAlert])->assertCanNotSeeTableRecords([$shown])
            ->removeTableFilter('type')
            ->filterTable('period', ['from' => now()->subDays(2)->toDateString(), 'until' => null])
            ->assertCanSeeTableRecords([$shown, $error])->assertCanNotSeeTableRecords([$oldAlert])
            ->filterTable('period', ['from' => null, 'until' => now()->subDays(5)->toDateString()])
            ->assertCanSeeTableRecords([$oldAlert])->assertCanNotSeeTableRecords([$shown, $error]);
    }

    #[Test]
    public function the_menu_badge_counts_the_errors_of_the_last_24_hours(): void
    {
        $this->assertNull(DisplayEventResource::getNavigationBadge());

        $this->event($this->a, DisplayEvent::Error);
        $this->event($this->a, DisplayEvent::Error, ['created_at' => now()->subDays(2)]);
        $this->event($this->a, DisplayEvent::Shown);

        $this->assertSame('1', DisplayEventResource::getNavigationBadge());
    }

    #[Test]
    public function the_retention_is_set_in_the_configuration(): void
    {
        $this->event($this->a, DisplayEvent::Shown, ['created_at' => now()->subDays(10)]);
        $this->artisan('model:prune', ['--model' => [DisplayEvent::class]])->assertSuccessful();
        $this->assertSame(1, DisplayEvent::query()->count(), 'kept: 30 days by default');

        Settings::set(['events.retention_days' => 5]);
        $this->artisan('model:prune', ['--model' => [DisplayEvent::class]])->assertSuccessful();

        $this->assertSame(0, DisplayEvent::query()->count());
    }

    #[Test]
    public function the_calendar_module_is_named_apart_from_the_journal(): void
    {
        $this->assertSame('Calendrier d’événements', ContentType::labels()[ContentType::Event]);
    }

    #[Test]
    public function a_broadcast_notes_its_transition(): void
    {
        $content = ContentModuleSync::class;
        $content = app($content)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']);

        app(DisplayBroadcaster::class)->show($this->a, $content);
        app(DisplayBroadcaster::class)->show($this->a->fresh()->forceFill(['transition_type' => 'slide', 'transition_direction' => 'up', 'transition_duration_ms' => 600]), $content);
        $this->a->update(['transition_type' => 'none']);
        app(DisplayBroadcaster::class)->show($this->a->fresh(), $content);

        $this->assertSame(
            ['Jusqu’au prochain contenu — fondu 400 ms', 'Jusqu’au prochain contenu — glissement vers haut 600 ms', 'Jusqu’au prochain contenu — sans transition'],
            DisplayEvent::query()->orderBy('id')->pluck('message')->all(),
        );
    }

    #[Test]
    public function connections_are_in_the_journal_but_not_in_the_dashboard_feed(): void
    {
        $shown = $this->event($this->a, DisplayEvent::Shown);
        $connected = $this->event($this->a, DisplayEvent::Connected);

        Livewire::test(ListDisplayEvents::class)->assertCanSeeTableRecords([$shown, $connected])->assertSee('Panneau connecté');
        Livewire::test(RecentActivityTable::class)->assertCanSeeTableRecords([$shown])->assertCanNotSeeTableRecords([$connected]);
    }

    private function sentContent(): Content
    {
        return app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']);
    }

    #[Test]
    public function a_broadcast_and_an_alert_link_to_their_history_entry(): void
    {
        app(DisplayBroadcaster::class)->show($this->a, $this->sentContent());
        Alert::factory()->create(['title' => 'PANNE']);
        app(DisplayAlertOverlay::class)->tick();

        $shown = DisplayEvent::query()->where('display_id', $this->a->id)->where('type', DisplayEvent::Shown)->sole();
        $alert = DisplayEvent::query()->where('display_id', $this->a->id)->where('type', DisplayEvent::Alert)->sole();
        $this->assertSame(DisplayHistory::Manual, $shown->history->source);
        $this->assertSame(DisplayHistory::Alert, $alert->history->source);

        Livewire::test(ListDisplayEvents::class)
            ->assertTableActionVisible('history', $shown)
            ->assertTableActionHasUrl('history', DisplayHistoryResource::getUrl('index', ['tableFilters' => ['entry' => ['id' => $shown->display_history_id]]]), $shown);
    }

    #[Test]
    public function events_without_an_image_have_no_link_and_a_purged_entry_empties_it(): void
    {
        $stopped = $this->event($this->a, DisplayEvent::Stopped);
        app(DisplayBroadcaster::class)->show($this->a, $this->sentContent());
        $shown = DisplayEvent::query()->where('type', DisplayEvent::Shown)->sole();

        Livewire::test(ListDisplayEvents::class)->assertTableActionHidden('history', $stopped)->assertTableActionVisible('history', $shown);

        $shown->history->delete();

        $this->assertNull($shown->fresh()->display_history_id);
        Livewire::test(ListDisplayEvents::class)->assertTableActionHidden('history', $shown);
    }

    #[Test]
    public function the_history_page_can_be_narrowed_to_one_entry(): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $content = $this->sentContent();
        $broadcaster->show($this->a, $content);
        $broadcaster->show($this->b, $content);
        [$first, $second] = DisplayHistory::query()->orderBy('id')->get()->all();

        Livewire::test(ListDisplayHistories::class)
            ->filterTable('entry', ['id' => $second->id])
            ->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);
    }
}
