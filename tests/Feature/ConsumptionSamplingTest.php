<?php

namespace Tests\Feature;

use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Support\Consumption\ConsumptionRecorder;
use App\Support\Consumption\ConsumptionStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConsumptionSamplingTest extends TestCase
{
    use RefreshDatabase;

    private AuthorizedSender $sender;

    protected function setUp(): void
    {
        parent::setUp();

        config(['senders.consumption.sample_interval' => 300]);
        $this->sender = AuthorizedSender::factory()->create();
    }

    private function at(string $time): Carbon
    {
        return Carbon::parse("2026-10-01 {$time}:00", config('app.timezone'));
    }

    private function push(string $time, float $value, string $metric = 'instant', string $unit = 'W', string $location = 'Salon', ?AuthorizedSender $sender = null): array
    {
        return app(ConsumptionRecorder::class)->record($sender ?? $this->sender, $location, 'electricity', $metric, $value, $unit, $this->at($time));
    }

    #[Test]
    public function pushes_in_the_same_slot_are_merged_into_one_averaged_sample(): void
    {
        $this->assertTrue($this->push('10:01', 100)['created']);
        $this->assertFalse($this->push('10:03', 200)['created']);
        $this->assertFalse($this->push('10:04', 300)['created']);

        $sample = ConsumptionReading::query()->sole();
        $this->assertSame('200.000', $sample->value);
        $this->assertSame(3, $sample->samples_count);
        $this->assertSame('10:00', $sample->sampled_at->timezone(config('app.timezone'))->format('H:i'));
        $this->assertSame('10:04', $sample->measured_at->timezone(config('app.timezone'))->format('H:i'));
    }

    #[Test]
    public function an_index_sample_keeps_the_latest_value_even_when_pushes_arrive_out_of_order(): void
    {
        $this->push('10:04', 105, 'index', 'kWh');
        $this->push('10:01', 101, 'index', 'kWh');

        $this->assertSame('105.000', ConsumptionReading::query()->sole()->value);
    }

    #[Test]
    public function slots_places_and_senders_are_sampled_separately(): void
    {
        $this->push('10:01', 1);
        $this->push('10:06', 1);
        $this->push('10:06', 1, location: 'Cuisine');
        $this->push('10:06', 1, sender: AuthorizedSender::factory()->create());

        $this->assertSame(4, ConsumptionReading::query()->count());
    }

    #[Test]
    public function the_api_answers_201_for_a_new_sample_and_200_for_a_merge(): void
    {
        $token = $this->sender->generateToken();
        $body = ['location' => 'Salon', 'value' => 100, 'unit' => 'W', 'measured_at' => '2026-10-01T10:01:00Z'];

        $this->withToken($token)->postJson('/api/consumption', $body)->assertCreated();
        $this->withToken($token)->postJson('/api/consumption', [...$body, 'measured_at' => '2026-10-01T10:02:00Z'])->assertOk();
        $this->withToken($token)->postJson('/api/consumption', [...$body, 'metric' => 'bogus'])->assertUnprocessable();

        $this->assertSame(1, ConsumptionReading::query()->count());
    }

    #[Test]
    public function instant_samples_give_the_latest_value_the_mean_and_the_energy(): void
    {
        $this->push('10:00', 100);
        $this->push('10:05', 200);
        $this->push('10:10', 300);
        $stats = new ConsumptionStats('Salon', 'electricity');

        $this->assertSame(300.0, $stats->instant());
        $this->assertSame(200.0, $stats->average($this->at('10:00')));
        $this->assertSame(150.0, $stats->average($this->at('10:00'), $this->at('10:05')));
        $this->assertSame(50.0, $stats->cumulative($this->at('10:00')));
        $this->assertSame('W', $stats->unit());
        $this->assertSame('W·h', $stats->cumulativeUnit());
    }

    #[Test]
    public function the_mean_weights_each_sample_by_the_pushes_it_merged(): void
    {
        $this->push('10:00', 100);
        $this->push('10:01', 100);
        $this->push('10:02', 100);
        $this->push('10:05', 500);

        $this->assertSame(200.0, (new ConsumptionStats('Salon', 'electricity'))->average($this->at('10:00')));
    }

    #[Test]
    public function an_index_gives_its_increase_its_hourly_rate_and_survives_a_reset(): void
    {
        $this->push('10:00', 100, 'index', 'kWh');
        $this->push('10:05', 100.5, 'index', 'kWh');
        $this->push('10:10', 101.5, 'index', 'kWh');
        $stats = new ConsumptionStats('Salon', 'electricity');

        $this->assertSame(1.5, $stats->cumulative($this->at('10:00')));
        $this->assertSame(1.5, $stats->cumulative($this->at('10:05')), 'the sample before the window is the baseline');
        $this->assertSame(9.0, $stats->average($this->at('10:00')));
        $this->assertSame(12.0, $stats->instant());
        $this->assertSame('kWh/h', $stats->unit());
        $this->assertSame('kWh', $stats->cumulativeUnit());

        $this->push('10:15', 0.2, 'index', 'kWh');
        $this->assertSame(1.7, $stats->cumulative($this->at('10:00')), 'a drop is read as a meter reset');
    }

    #[Test]
    public function stats_are_null_without_samples_and_can_be_limited_to_one_sender(): void
    {
        $other = AuthorizedSender::factory()->create();
        $this->push('10:00', 100);
        $this->push('10:00', 300, sender: $other);

        $this->assertNull((new ConsumptionStats('Garage', 'electricity'))->instant());
        $this->assertNull((new ConsumptionStats('Salon', 'electricity'))->average($this->at('11:00')));
        $this->assertSame(100.0, (new ConsumptionStats('Salon', 'electricity', $this->sender->id))->instant());
    }

    #[Test]
    public function old_samples_are_pruned(): void
    {
        $old = ConsumptionReading::factory()->create(['sampled_at' => now()->subDays(500)]);
        $recent = ConsumptionReading::factory()->create();

        $this->artisan('model:prune', ['--model' => [ConsumptionReading::class]])->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
    }
}
