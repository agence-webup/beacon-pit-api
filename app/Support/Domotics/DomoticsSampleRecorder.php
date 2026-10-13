<?php

namespace App\Support\Domotics;

use App\Models\AuthorizedSender;
use App\Models\DomoticsSample;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the history of a domotics push: pushes landing in the same time slot are merged into one sample
 * (averaged, with the lowest and highest value of the slot).
 */
final class DomoticsSampleRecorder
{
    public function record(AuthorizedSender $sender, string $location, string $metric, float $value, Carbon $measuredAt): DomoticsSample
    {
        $key = [
            'authorized_sender_id' => $sender->id,
            'location' => $location,
            'metric' => $metric,
            'sampled_at' => $this->slot($measuredAt),
        ];

        try {
            return DB::transaction(fn () => $this->upsert($key, $value));
        } catch (UniqueConstraintViolationException) {
            // A concurrent push created the slot between our read and our insert: merge into it.
            return DB::transaction(fn () => $this->upsert($key, $value));
        }
    }

    public function interval(): int
    {
        return max(1, (int) config('senders.domotics.sample_interval', 300));
    }

    public function slot(Carbon $at): Carbon
    {
        $interval = $this->interval();

        return Carbon::createFromTimestamp(intdiv($at->getTimestamp(), $interval) * $interval, config('app.timezone'));
    }

    /**
     * @param  array<string, mixed>  $key
     */
    private function upsert(array $key, float $value): DomoticsSample
    {
        $sample = DomoticsSample::query()->where($key)->lockForUpdate()->first();

        if ($sample === null) {
            return DomoticsSample::query()->create([
                ...$key,
                'value' => $value,
                'min_value' => $value,
                'max_value' => $value,
                'samples_count' => 1,
            ]);
        }

        $count = $sample->samples_count;

        $sample->forceFill([
            'value' => round(((float) $sample->value * $count + $value) / ($count + 1), 2),
            'min_value' => min((float) $sample->min_value, $value),
            'max_value' => max((float) $sample->max_value, $value),
            'samples_count' => $count + 1,
        ])->save();

        return $sample;
    }
}
