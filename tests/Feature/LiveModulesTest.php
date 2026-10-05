<?php

namespace Tests\Feature;

use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Models\Content;
use App\Models\Display;
use App\Models\DomoticsReading;
use App\Models\Order;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DynamicDisplayRefresh;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LiveModulesTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $now;

    protected function setUp(): void
    {
        parent::setUp();

        // A Thursday, 14:30 in Paris.
        $this->now = Carbon::parse('2026-10-01 14:30:00', 'Europe/Paris');
        $this->travelTo($this->now);
    }

    // --- POST /api/domotics ---

    #[Test]
    public function the_domotics_endpoint_needs_its_own_ability(): void
    {
        $payload = ['location' => 'Salon', 'metric' => 'temperature', 'value' => 21.5];
        $this->postJson('/api/domotics', $payload)->assertUnauthorized();

        $without = AuthorizedSender::factory()->allowing([SenderAbility::Orders])->create();
        $this->withToken($without->generateToken())->postJson('/api/domotics', $payload)->assertForbidden();

        $with = AuthorizedSender::factory()->allowing([SenderAbility::Domotics])->create();
        $this->withToken($with->generateToken())->postJson('/api/domotics', $payload)->assertCreated();
    }

    #[Test]
    public function a_reading_replaces_the_previous_value_of_the_same_place_and_metric(): void
    {
        $token = $this->domoticsSender();

        $first = $this->withToken($token)->postJson('/api/domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 20])->assertCreated();
        $this->travel(5)->minutes();
        $second = $this->withToken($token)->postJson('/api/domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 22.5])->assertOk();
        $this->withToken($token)->postJson('/api/domotics', ['location' => 'Chambre', 'metric' => 'temperature', 'value' => 19])->assertCreated();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(2, DomoticsReading::query()->count());
        $this->assertSame('22.50', DomoticsReading::query()->where('location', 'Salon')->sole()->value);
    }

    #[Test]
    public function a_late_retry_does_not_overwrite_a_newer_value(): void
    {
        $token = $this->domoticsSender();
        $this->withToken($token)->postJson('/api/domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 22, 'measured_at' => '2026-10-01T14:00:00+02:00']);

        $this->withToken($token)->postJson('/api/domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 10, 'measured_at' => '2026-10-01T13:00:00+02:00'])->assertOk();

        $this->assertSame('22.00', DomoticsReading::query()->sole()->value);
    }

    #[Test]
    #[DataProvider('invalidReadings')]
    public function an_invalid_reading_is_rejected(array $payload, string $field): void
    {
        $this->withToken($this->domoticsSender())->postJson('/api/domotics', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReadings(): array
    {
        return [
            'no location' => [['metric' => 'temperature', 'value' => 20], 'location'],
            'unknown metric' => [['location' => 'Salon', 'metric' => 'light', 'value' => 1], 'metric'],
            'humidity above 100' => [['location' => 'Salon', 'metric' => 'humidity', 'value' => 150], 'value'],
            'absurd temperature' => [['location' => 'Salon', 'metric' => 'temperature', 'value' => 900], 'value'],
            'not a number' => [['location' => 'Salon', 'metric' => 'temperature', 'value' => 'chaud'], 'value'],
        ];
    }

    // --- Orders module ---

    #[Test]
    public function the_orders_sources_count_and_sum_by_period_in_the_display_timezone(): void
    {
        $this->order('2026-10-01 09:00', 100.4);   // today
        $this->order('2026-10-01 00:10', 50);      // today, just after local midnight
        $this->order('2026-09-30 23:50', 10);      // yesterday evening: this week, but September
        $this->order('2026-09-28 10:00', 200);     // Monday of this week, September
        $this->order('2026-09-20 10:00', 999);     // before the week
        $this->order('2026-10-02 10:00', 7);       // the future: not counted yet

        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('2', $sources->resolve('stats.orders.today.count', null, $this->now));
        $this->assertSame('150', $sources->resolve('stats.orders.today.amount', null, $this->now));
        $this->assertSame('4', $sources->resolve('stats.orders.week.count', null, $this->now));
        $this->assertSame('360', $sources->resolve('stats.orders.week.amount', null, $this->now));
        $this->assertSame('2', $sources->resolve('stats.orders.month.count', null, $this->now));
        $this->assertSame('2 CMD', $sources->resolve('stats.orders.today.count', '{value} CMD', $this->now));
    }

    #[Test]
    public function without_any_order_the_counters_show_zero(): void
    {
        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('0', $sources->resolve('stats.orders.today.count', null, $this->now));
        $this->assertSame('0', $sources->resolve('stats.orders.month.amount', null, $this->now));
    }

    #[Test]
    public function an_order_pushed_through_the_api_shows_on_the_panel_at_the_next_refresh(): void
    {
        $sender = AuthorizedSender::factory()->allowing([SenderAbility::Orders])->create();
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'stats', ['period' => 'today', 'metric' => 'count', 'format' => 'value']);
        $before = app(PanelPreview::class)->renderContent($content->fresh())->litPixels();

        foreach ([1, 2, 3] as $n) {
            $this->withToken($sender->generateToken())->postJson('/api/orders', [
                'external_id' => "W-{$n}", 'amount' => 10, 'items_count' => 1, 'ordered_at' => now()->toIso8601String(),
            ])->assertCreated();
        }

        $this->assertNotSame($before, app(PanelPreview::class)->renderContent($content->fresh())->litPixels());
        $this->assertSame(30, app(DynamicDisplayRefresh::class)->intervalSeconds($content->fresh()));
    }

    // --- Domotics module ---

    #[Test]
    public function temperature_and_humidity_are_the_average_of_the_places_that_reported_recently(): void
    {
        $this->reading('Salon', 'temperature', 20, '14:20');
        $this->reading('Chambre', 'temperature', 23, '14:25');
        $this->reading('Garage', 'temperature', 5, '10:00');   // too old
        $this->reading('Salon', 'humidity', 45, '14:20');

        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('21.5', $sources->resolve('domotics.temperature', null, $this->now));
        $this->assertSame('21.5°', $sources->resolve('domotics.temperature', '{value}°', $this->now));
        $this->assertSame('45%', $sources->resolve('domotics.humidity', '{value}%', $this->now));
    }

    #[Test]
    public function a_value_that_is_missing_or_too_old_shows_dashes_whatever_the_format(): void
    {
        $this->reading('Salon', 'temperature', 20, '09:00');
        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('--', $sources->resolve('domotics.temperature', '{value}°', $this->now));
        $this->assertSame('--', $sources->resolve('domotics.humidity', '{value}%', $this->now));
        $this->assertSame('--', $sources->resolve('domotics.consumption', '{value}W', $this->now));
    }

    #[Test]
    public function consumption_is_the_electric_power_in_watts_summed_over_the_places(): void
    {
        $sender = AuthorizedSender::factory()->create();
        $this->consumption($sender, 'Salon', 'instant', 'W', 850, '14:25');
        $this->consumption($sender, 'Cuisine', 'instant', 'kW', 1.2, '14:26');
        $this->consumption($sender, 'Garage', 'instant', 'kW', 3, '09:00');     // too old
        $this->consumption($sender, 'Bureau', 'instant', 'foo', 77, '14:26');   // unknown unit: left out

        $this->assertSame('2050', app(PreviewSourceRegistry::class)->resolve('domotics.consumption', null, $this->now));
        $this->assertSame('2050W', app(PreviewSourceRegistry::class)->resolve('domotics.consumption', '{value}W', $this->now));
    }

    #[Test]
    public function a_meter_index_is_read_as_the_rate_between_its_last_two_samples(): void
    {
        $sender = AuthorizedSender::factory()->create();
        $this->consumption($sender, 'Maison', 'index', 'kWh', 100.0, '14:00');
        $this->consumption($sender, 'Maison', 'index', 'kWh', 100.5, '14:30');   // +0.5 kWh in 30 min = 1 kW

        $this->assertSame('1000', app(PreviewSourceRegistry::class)->resolve('domotics.consumption', null, $this->now));
    }

    #[Test]
    public function water_and_gas_do_not_count_as_electric_consumption(): void
    {
        $sender = AuthorizedSender::factory()->create();
        $this->consumption($sender, 'Maison', 'instant', 'W', 500, '14:25', 'water');

        $this->assertSame('--', app(PreviewSourceRegistry::class)->resolve('domotics.consumption', null, $this->now));
    }

    #[Test]
    public function a_domotics_content_renders_and_refreshes_on_its_own(): void
    {
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'domotics', ['metrics' => ['temperature', 'humidity', 'consumption'], 'color' => '#FFFFFF']);
        $empty = app(PanelPreview::class)->renderContent($content->fresh())->litPixels();

        $this->reading('Salon', 'temperature', 21, '14:29');

        $this->assertNotEmpty($empty);
        $this->assertNotSame($empty, app(PanelPreview::class)->renderContent($content->fresh())->litPixels());
        $this->assertSame(30, app(DynamicDisplayRefresh::class)->intervalSeconds($content->fresh()));
        $this->assertNotNull(app(DisplayBroadcaster::class)->show(Display::factory()->create(), $content->fresh()));
    }

    private function domoticsSender(): string
    {
        return AuthorizedSender::factory()->allowing([SenderAbility::Domotics])->create()->generateToken();
    }

    private function order(string $at, float $amount): void
    {
        Order::factory()->create(['amount' => $amount, 'ordered_at' => Carbon::parse($at, 'Europe/Paris')->setTimezone(config('app.timezone'))]);
    }

    private function reading(string $location, string $metric, float $value, string $time): void
    {
        DomoticsReading::query()->create([
            'authorized_sender_id' => AuthorizedSender::factory()->create()->id,
            'location' => $location,
            'metric' => $metric,
            'value' => $value,
            'measured_at' => Carbon::parse("2026-10-01 {$time}", 'Europe/Paris')->setTimezone(config('app.timezone')),
        ]);
    }

    private function consumption(AuthorizedSender $sender, string $location, string $metric, string $unit, float $value, string $time, string $kind = 'electricity'): void
    {
        $at = Carbon::parse("2026-10-01 {$time}", 'Europe/Paris')->setTimezone(config('app.timezone'));

        ConsumptionReading::factory()->create([
            'authorized_sender_id' => $sender->id,
            'location' => $location,
            'kind' => $kind,
            'metric' => $metric,
            'unit' => $unit,
            'value' => $value,
            'measured_at' => $at,
            'sampled_at' => $at,
        ]);
    }
}
