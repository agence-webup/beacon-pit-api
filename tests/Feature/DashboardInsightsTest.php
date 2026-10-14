<?php

namespace Tests\Feature;

use App\Filament\Widgets\ActiveAlertsTable;
use App\Filament\Widgets\DisplayAvailabilityWidget;
use App\Filament\Widgets\EnergyConsumptionChart;
use App\Filament\Widgets\EnergyStatsOverview;
use App\Models\Alert;
use App\Models\ConsumptionReading;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\User;
use App\Support\AlertLevel;
use App\Support\Consumption\ConsumptionSeries;
use App\Support\Consumption\ElectricityUnits;
use App\Support\Display\DisplayAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-12 12:00:00');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    #[Test]
    public function active_alerts_are_listed_most_severe_first_and_can_be_resolved(): void
    {
        $info = Alert::factory()->create(['level' => AlertLevel::Info, 'occurred_at' => now()]);
        $critical = Alert::factory()->create(['level' => AlertLevel::Critical, 'occurred_at' => now()->subHour()]);
        $resolved = Alert::factory()->create(['resolved_at' => now()]);

        Livewire::test(ActiveAlertsTable::class)
            ->assertCanSeeTableRecords([$critical, $info], inOrder: true)
            ->assertCanNotSeeTableRecords([$resolved])
            ->callTableAction('resolve', $critical);

        $this->assertFalse($critical->fresh()->isActive());
    }

    #[Test]
    public function the_alerts_widget_stays_on_the_page_but_is_hidden_without_active_alert(): void
    {
        $this->assertTrue(ActiveAlertsTable::canView());
        $this->get('/admin')->assertOk()->assertSeeLivewire(ActiveAlertsTable::class);

        $this->assertFalse(Livewire::test(ActiveAlertsTable::class)->instance()->hasActiveAlerts());
        Livewire::test(ActiveAlertsTable::class)->assertSeeHtml('wire:poll.10s');

        Alert::factory()->create();

        $this->assertTrue(Livewire::test(ActiveAlertsTable::class)->instance()->hasActiveAlerts());
    }

    #[Test]
    public function availability_is_rebuilt_from_connection_events(): void
    {
        $display = Display::factory()->for($this->user)->create(['created_at' => now()->subDays(3)]);
        // Connected before the window, lost 12 h ago, back 6 h ago: 6 h down out of 24.
        $this->event($display, DisplayEvent::Connected, now()->subDays(2));
        $this->event($display, DisplayEvent::Disconnected, now()->subHours(12));
        $this->event($display, DisplayEvent::Connected, now()->subHours(6));

        $result = (new DisplayAvailability(now()->subDay(), now(), 24))->for($display);

        $this->assertEqualsWithDelta(0.75, $result['uptime'], 0.0001);
        $this->assertSame(1.0, $result['buckets'][0]);
        $this->assertSame(0.0, $result['buckets'][14]);
        $this->assertSame(1.0, $result['buckets'][23]);
    }

    #[Test]
    public function a_panel_gone_silent_without_a_logged_disconnection_counts_as_offline(): void
    {
        config(['display.websocket.ping_interval' => 30]);
        $display = Display::factory()->for($this->user)->create(['created_at' => now()->subDays(3), 'last_seen_at' => now()->subHours(6)]);
        $this->event($display, DisplayEvent::Connected, now()->subDays(2));

        $result = (new DisplayAvailability(now()->subDay(), now(), 24))->for($display);

        // Connected for the first 18 h of the window, then silent for the last 6 h.
        $this->assertEqualsWithDelta(0.75, $result['uptime'], 0.0001);
        $this->assertSame(1.0, $result['buckets'][17]);
        $this->assertSame(0.0, $result['buckets'][23]);
    }

    #[Test]
    public function a_panel_still_answering_stays_connected(): void
    {
        config(['display.websocket.ping_interval' => 30]);
        $display = Display::factory()->for($this->user)->create(['created_at' => now()->subDays(3), 'last_seen_at' => now()->subSeconds(20)]);
        $this->event($display, DisplayEvent::Connected, now()->subDays(2));

        $this->assertEqualsWithDelta(1.0, (new DisplayAvailability(now()->subDay(), now(), 24))->for($display)['uptime'], 0.0001);
    }

    #[Test]
    public function availability_is_unknown_without_events_or_before_the_panel_existed(): void
    {
        $never = Display::factory()->for($this->user)->create(['created_at' => now()->subDays(3)]);
        $recent = Display::factory()->for($this->user)->create(['created_at' => now()->subHours(6)]);
        $this->event($recent, DisplayEvent::Connected, now()->subHours(6));

        $availability = new DisplayAvailability(now()->subDay(), now(), 24);

        $this->assertNull($availability->for($never)['uptime']);
        $this->assertSame(array_fill(0, 24, null), $availability->for($never)['buckets']);
        $this->assertNull($availability->for($recent)['buckets'][0]);
        $this->assertSame(1.0, $availability->for($recent)['buckets'][23]);
    }

    #[Test]
    public function the_availability_widget_renders_every_display(): void
    {
        $display = Display::factory()->for($this->user)->create(['name' => 'Panneau Hall']);

        Livewire::test(DisplayAvailabilityWidget::class)
            ->assertSee('Panneau Hall')
            ->set('period', '7d')
            ->assertSee('Panneau Hall');
    }

    #[Test]
    public function electricity_units_are_converted_or_left_out(): void
    {
        $this->assertSame(1.5, ElectricityUnits::toKw(1500, 'W'));
        $this->assertSame(2.0, ElectricityUnits::toKw(2, 'kW'));
        $this->assertNull(ElectricityUnits::toKw(2, 'm3'));
        $this->assertSame(0.5, ElectricityUnits::toKwh(500, 'Wh'));
        $this->assertSame(3.0, ElectricityUnits::toKwh(3, 'kWh'));
        $this->assertNull(ElectricityUnits::toKwh(null, 'kWh'));
    }

    #[Test]
    public function the_series_gives_the_mean_power_of_each_place_in_kw(): void
    {
        $this->sample('Salon', 'instant', 1000, 'W', now()->subHours(2)->addMinutes(5));
        $this->sample('Salon', 'instant', 3000, 'W', now()->subHours(2)->addMinutes(10));
        $this->sample('Garage', 'instant', 2, 'kW', now()->subMinutes(5));

        $series = (new ConsumptionSeries(now()->subDay(), now(), 24))->perLocation();

        $this->assertSame(['Garage', 'Salon'], array_keys($series));
        $this->assertSame(2.0, $series['Garage'][23]);
        $this->assertSame(2.0, $series['Salon'][22]);
        $this->assertNull($series['Salon'][0]);
    }

    #[Test]
    public function the_window_ends_on_the_close_of_the_current_bucket(): void
    {
        Carbon::setTestNow('2026-10-12 12:34:56');

        $series = ConsumptionSeries::ending(now(), 24, 24);
        $starts = $series->starts();

        $this->assertSame('2026-10-11 13:00:00', $starts[0]->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-12 12:00:00', $starts[23]->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function a_meter_index_is_turned_into_a_mean_power(): void
    {
        $this->sample('Salon', 'index', 100, 'kWh', now()->subHours(3)->addMinutes(5));
        $this->sample('Salon', 'index', 101.5, 'kWh', now()->subHours(2)->addMinutes(30));

        $series = (new ConsumptionSeries(now()->subDay(), now(), 24))->perLocation();

        // 1.5 kWh gained in the bucket of the second sample, which lasts one hour.
        $this->assertSame(1.5, $series['Salon'][22]);
    }

    #[Test]
    public function the_energy_widgets_render_with_data(): void
    {
        $this->sample('Salon', 'instant', 1500, 'W', now()->subMinutes(5));

        $this->assertTrue(EnergyStatsOverview::canView());
        $this->assertTrue(EnergyConsumptionChart::canView());

        Livewire::test(EnergyStatsOverview::class)->assertSee('Puissance actuelle');
        Livewire::test(EnergyConsumptionChart::class)->set('filter', '7d')->assertOk();
    }

    #[Test]
    public function a_place_with_a_single_value_is_drawn_as_a_dot(): void
    {
        $this->sample('Cuisine', 'instant', 500, 'W', now()->subMinutes(5));
        $this->sample('Salon', 'instant', 1000, 'W', now()->subHours(3));
        $this->sample('Salon', 'instant', 2000, 'W', now()->subMinutes(5));

        $widget = Livewire::test(EnergyConsumptionChart::class)->instance();
        $data = (new \ReflectionMethod($widget, 'getData'))->invoke($widget);
        $radius = collect($data['datasets'])->pluck('pointRadius', 'label');

        $this->assertSame(4, $radius['Cuisine']);
        $this->assertSame(0, $radius['Salon']);
    }

    #[Test]
    public function the_energy_widgets_are_hidden_without_any_reading(): void
    {
        $this->assertFalse(EnergyStatsOverview::canView());
        $this->assertFalse(EnergyConsumptionChart::canView());
    }

    #[Test]
    public function the_dashboard_renders_with_every_new_widget(): void
    {
        Alert::factory()->create();
        Display::factory()->for($this->user)->create();
        $this->sample('Salon', 'instant', 1500, 'W', now()->subMinutes(5));

        $this->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(ActiveAlertsTable::class)
            ->assertSeeLivewire(DisplayAvailabilityWidget::class)
            ->assertSeeLivewire(EnergyStatsOverview::class)
            ->assertSeeLivewire(EnergyConsumptionChart::class);
    }

    private function event(Display $display, string $type, Carbon $at): void
    {
        DisplayEvent::query()->create(['display_id' => $display->id, 'type' => $type, 'created_at' => $at]);
    }

    private function sample(string $location, string $metric, float $value, string $unit, Carbon $at): void
    {
        ConsumptionReading::factory()->create([
            'location' => $location,
            'metric' => $metric,
            'value' => $value,
            'unit' => $unit,
            'measured_at' => $at,
            'sampled_at' => $at,
        ]);
    }
}
