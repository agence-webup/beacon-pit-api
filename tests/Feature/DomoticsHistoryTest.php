<?php

namespace Tests\Feature;

use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Models\DomoticsSample;
use App\Support\Preview\PreviewSourceRegistry;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DomoticsHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $now;

    private AuthorizedSender $sender;

    protected function setUp(): void
    {
        parent::setUp();

        // A Thursday, 14:30 in Paris: the week started on 2026-09-28, the month on 2026-10-01.
        $this->now = Carbon::parse('2026-10-01 14:30:00', 'Europe/Paris');
        $this->travelTo($this->now);
        config(['senders.consumption.sample_interval' => 300]);
        $this->sender = AuthorizedSender::factory()->allowing([SenderAbility::Domotics])->create();
    }

    #[Test]
    public function every_push_feeds_the_history_and_pushes_of_the_same_slot_are_merged(): void
    {
        $token = $this->sender->generateToken();
        $body = ['location' => 'Salon', 'metric' => 'temperature'];

        $this->withToken($token)->postJson('/api/domotics', [...$body, 'value' => 20, 'measured_at' => '2026-10-01T14:21:00+02:00'])->assertCreated();
        $this->withToken($token)->postJson('/api/domotics', [...$body, 'value' => 24, 'measured_at' => '2026-10-01T14:24:00+02:00'])->assertOk();
        $this->withToken($token)->postJson('/api/domotics', [...$body, 'value' => 22, 'measured_at' => '2026-10-01T14:26:00+02:00'])->assertOk();

        $this->assertSame(2, DomoticsSample::query()->count());
        $merged = DomoticsSample::query()->orderBy('sampled_at')->first();
        $this->assertSame('22.00', $merged->value);
        $this->assertSame('20.00', $merged->min_value);
        $this->assertSame('24.00', $merged->max_value);
        $this->assertSame(2, $merged->samples_count);
    }

    #[Test]
    public function a_late_retry_still_reaches_the_history_without_replacing_the_present_value(): void
    {
        $token = $this->sender->generateToken();
        $this->withToken($token)->postJson('/api/domotics', ['location' => 'Salon', 'metric' => 'humidity', 'value' => 50, 'measured_at' => '2026-10-01T14:00:00+02:00']);
        $this->withToken($token)->postJson('/api/domotics', ['location' => 'Salon', 'metric' => 'humidity', 'value' => 40, 'measured_at' => '2026-10-01T09:00:00+02:00']);

        $this->assertSame(2, DomoticsSample::query()->count());
        $this->assertSame('50.00', $this->sender->domoticsReadings()->sole()->value);
    }

    #[Test]
    public function temperature_and_humidity_statistics_follow_the_period(): void
    {
        $this->sample('temperature', 18, '2026-10-01 08:00');
        $this->sample('temperature', 24, '2026-10-01 12:00');
        $this->sample('temperature', 10, '2026-09-30 12:00');   // this week, not this month
        $this->sample('temperature', 5, '2026-09-20 12:00');    // neither
        $this->sample('humidity', 40, '2026-10-01 08:00');
        $this->sample('humidity', 60, '2026-10-01 12:00');

        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('21.0', $sources->resolve('domotics.temperature.today.avg', null, $this->now));
        $this->assertSame('18.0', $sources->resolve('domotics.temperature.today.min', null, $this->now));
        $this->assertSame('24.0', $sources->resolve('domotics.temperature.today.max', '{value}', $this->now));
        $this->assertSame('10.0', $sources->resolve('domotics.temperature.week.min', null, $this->now));
        $this->assertSame('18.0', $sources->resolve('domotics.temperature.month.min', null, $this->now));
        $this->assertSame('50', $sources->resolve('domotics.humidity.today.avg', '{value}', $this->now));
        $this->assertSame('60%', $sources->resolve('domotics.humidity.month.max', '{value}%', $this->now));
    }

    #[Test]
    public function the_average_weighs_a_sample_by_the_pushes_it_merges(): void
    {
        $this->sample('temperature', 20, '2026-10-01 08:00', count: 3);
        $this->sample('temperature', 24, '2026-10-01 09:00', count: 1);

        $this->assertSame('21.0', app(PreviewSourceRegistry::class)->resolve('domotics.temperature.today.avg', null, $this->now));
    }

    #[Test]
    public function the_temperature_can_be_shown_in_fahrenheit(): void
    {
        $this->sample('temperature', 21, '2026-10-01 08:00');
        $this->reading('Salon', 'temperature', 21);

        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('69.8', $sources->resolve('domotics.temperature.today.avg.f', null, $this->now));
        $this->assertSame('69.8°F', $sources->resolve('domotics.temperature.now.value.f', '{value}°F', $this->now));
    }

    #[Test]
    public function without_history_every_statistic_shows_dashes(): void
    {
        $sources = app(PreviewSourceRegistry::class);

        foreach (['domotics.temperature.today.avg', 'domotics.humidity.week.max', 'domotics.consumption.month.avg', 'domotics.consumption.today.total', 'domotics.consumption.today.max.kw'] as $key) {
            $this->assertSame('--', $sources->resolve($key, '{value}x', $this->now), $key);
        }
    }

    #[Test]
    public function consumption_statistics_cover_the_average_the_peaks_and_the_energy_used(): void
    {
        $this->consumption('Salon', 1000, '2026-10-01 10:00');
        $this->consumption('Salon', 3000, '2026-10-01 12:00');
        $this->consumption('Salon', 9000, '2026-09-20 12:00');   // not this month

        $sources = app(PreviewSourceRegistry::class);

        $this->assertSame('2000', $sources->resolve('domotics.consumption.today.avg', null, $this->now));
        $this->assertSame('2.00', $sources->resolve('domotics.consumption.today.avg.kw', null, $this->now));
        $this->assertSame('3000', $sources->resolve('domotics.consumption.today.max', null, $this->now));
        $this->assertSame('1000', $sources->resolve('domotics.consumption.month.min', null, $this->now));
        $this->assertSame('3.00', $sources->resolve('domotics.consumption.today.max.kw', null, $this->now));
        // 1000 W and 3000 W, one 5-minute slot each: 4000 W × 5 min = 333 Wh.
        $this->assertSame('0.3', $sources->resolve('domotics.consumption.today.total', null, $this->now));
        $this->assertSame('0.3kWh', $sources->resolve('domotics.consumption.today.total', '{value}kWh', $this->now));
    }

    #[Test]
    public function consumption_peaks_add_up_the_places_of_the_same_slot(): void
    {
        $this->consumption('Salon', 500, '2026-10-01 10:00');
        $this->consumption('Cuisine', 1500, '2026-10-01 10:00');
        $this->consumption('Salon', 700, '2026-10-01 12:00');

        $this->assertSame('2000', app(PreviewSourceRegistry::class)->resolve('domotics.consumption.today.max', null, $this->now));
        $this->assertSame('700', app(PreviewSourceRegistry::class)->resolve('domotics.consumption.today.min', null, $this->now));
    }

    private function sample(string $metric, float $value, string $at, int $count = 1): void
    {
        DomoticsSample::query()->create([
            'authorized_sender_id' => $this->sender->id,
            'location' => 'Salon',
            'metric' => $metric,
            'value' => $value,
            'min_value' => $value,
            'max_value' => $value,
            'samples_count' => $count,
            'sampled_at' => Carbon::parse($at, 'Europe/Paris')->setTimezone(config('app.timezone')),
        ]);
    }

    private function reading(string $location, string $metric, float $value): void
    {
        $this->sender->domoticsReadings()->create(['location' => $location, 'metric' => $metric, 'value' => $value, 'measured_at' => now()]);
    }

    private function consumption(string $location, float $watts, string $at): void
    {
        $slot = Carbon::parse($at, 'Europe/Paris')->setTimezone(config('app.timezone'));

        ConsumptionReading::factory()->create([
            'authorized_sender_id' => $this->sender->id,
            'location' => $location,
            'kind' => 'electricity',
            'metric' => 'instant',
            'unit' => 'W',
            'value' => $watts,
            'measured_at' => $slot,
            'sampled_at' => $slot,
        ]);
    }
}
