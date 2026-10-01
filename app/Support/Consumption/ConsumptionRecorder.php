<?php

namespace App\Support\Consumption;

use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores a consumption push as a sample: pushes landing in the same time slot are merged into one row.
 */
final class ConsumptionRecorder
{
    /**
     * @return array{reading: ConsumptionReading, created: bool}
     */
    public function record(AuthorizedSender $sender, string $location, string $kind, string $metric, float $value, string $unit, Carbon $measuredAt): array
    {
        $key = [
            'authorized_sender_id' => $sender->id,
            'location' => $location,
            'kind' => $kind,
            'metric' => $metric,
            'sampled_at' => $this->slot($measuredAt),
        ];

        try {
            return DB::transaction(fn () => $this->upsert($key, $unit, $value, $measuredAt));
        } catch (UniqueConstraintViolationException) {
            // A concurrent push created the slot between our read and our insert: merge into it.
            return DB::transaction(fn () => $this->upsert($key, $unit, $value, $measuredAt));
        }
    }

    public function interval(): int
    {
        return max(1, (int) config('senders.consumption.sample_interval', 300));
    }

    public function slot(Carbon $at): Carbon
    {
        $interval = $this->interval();

        return Carbon::createFromTimestamp(intdiv($at->getTimestamp(), $interval) * $interval, config('app.timezone'));
    }

    /**
     * @param  array<string, mixed>  $key
     * @return array{reading: ConsumptionReading, created: bool}
     */
    private function upsert(array $key, string $unit, float $value, Carbon $measuredAt): array
    {
        $reading = ConsumptionReading::query()->where($key)->lockForUpdate()->first();

        if ($reading === null) {
            return ['reading' => ConsumptionReading::query()->create([
                ...$key,
                'value' => $value,
                'unit' => $unit,
                'samples_count' => 1,
                'measured_at' => $measuredAt,
            ]), 'created' => true];
        }

        $count = $reading->samples_count;
        $latest = $measuredAt->greaterThanOrEqualTo($reading->measured_at);

        $reading->forceFill([
            'value' => $key['metric'] === 'index'
                ? ($latest ? $value : (float) $reading->value)
                : round(((float) $reading->value * $count + $value) / ($count + 1), 3),
            'unit' => $unit,
            'samples_count' => $count + 1,
            'measured_at' => $latest ? $measuredAt : $reading->measured_at,
        ])->save();

        return ['reading' => $reading, 'created' => false];
    }
}
