<?php

namespace App\Support\Consumption;

use App\Models\ConsumptionReading;
use App\Support\ConsumptionMetric;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Instantaneous value, average and total of one place and kind, computed from the stored samples.
 *
 * Instant samples (a rate, like W): the instant value is the latest sample, the average is the mean of the
 * samples, the total is rate × time (W → Wh). Index samples (a meter, like kWh): the total is the sum of the
 * meter's increases (a drop is read as a reset), the average is that total per hour, and the instant value is
 * the rate between the last two samples. The place is looked up across every sender unless one is given.
 */
final class ConsumptionStats
{
    public function __construct(
        private readonly string $location,
        private readonly string $kind,
        private readonly ?int $senderId = null,
    ) {}

    /**
     * The latest rate: the last sample for an instant metric, the rate over the last two samples for an index.
     */
    public function instant(): ?float
    {
        $last = $this->query()->orderByDesc('sampled_at')->limit(2)->get()->reverse()->values();

        if ($last->isEmpty()) {
            return null;
        }

        if ($last->last()->metric === ConsumptionMetric::Instant) {
            return (float) $last->last()->value;
        }

        return $last->count() < 2 ? null : $this->ratePerHour($last->first(), $last->last());
    }

    public function average(Carbon $since, ?Carbon $until = null): ?float
    {
        $samples = $this->window($since, $until);

        if ($samples->isEmpty()) {
            return null;
        }

        if ($samples->last()->metric === ConsumptionMetric::Instant) {
            $weight = $samples->sum('samples_count');

            return round($samples->sum(fn (ConsumptionReading $sample): float => (float) $sample->value * $sample->samples_count) / $weight, 3);
        }

        $hours = $this->windowHours($samples, $since, $until);
        $total = $this->indexTotal($samples, $this->baseline($since));

        return $hours > 0 ? round($total / $hours, 3) : null;
    }

    public function cumulative(Carbon $since, ?Carbon $until = null): ?float
    {
        $samples = $this->window($since, $until);

        if ($samples->isEmpty()) {
            return null;
        }

        if ($samples->last()->metric === ConsumptionMetric::Instant) {
            $hours = (new ConsumptionRecorder)->interval() / 3600;

            return round($samples->sum(fn (ConsumptionReading $sample): float => (float) $sample->value * $hours), 3);
        }

        return round($this->indexTotal($samples, $this->baseline($since)), 3);
    }

    /**
     * The unit of {@see instant()} and {@see average()}: the sample unit, per hour for a meter index.
     */
    public function unit(): ?string
    {
        $last = $this->query()->orderByDesc('sampled_at')->first();

        return match (true) {
            $last === null => null,
            $last->metric === ConsumptionMetric::Index => "{$last->unit}/h",
            default => $last->unit,
        };
    }

    /**
     * The unit of {@see cumulative()}: the meter unit, or the rate unit times hours for an instant metric.
     */
    public function cumulativeUnit(): ?string
    {
        $last = $this->query()->orderByDesc('sampled_at')->first();

        return match (true) {
            $last === null => null,
            $last->metric === ConsumptionMetric::Index => $last->unit,
            default => "{$last->unit}·h",
        };
    }

    /**
     * @return Builder<ConsumptionReading>
     */
    private function query()
    {
        return ConsumptionReading::query()
            ->where('location', $this->location)
            ->where('kind', $this->kind)
            ->when($this->senderId !== null, fn ($query) => $query->where('authorized_sender_id', $this->senderId));
    }

    /**
     * @return Collection<int, ConsumptionReading>
     */
    private function window(Carbon $since, ?Carbon $until): Collection
    {
        return $this->query()
            ->where('sampled_at', '>=', $since)
            ->when($until !== null, fn ($query) => $query->where('sampled_at', '<=', $until))
            ->orderBy('sampled_at')
            ->get();
    }

    /**
     * The last sample before the window, so the first increase of the window is counted.
     */
    private function baseline(Carbon $since): ?ConsumptionReading
    {
        return $this->query()->where('sampled_at', '<', $since)->orderByDesc('sampled_at')->first();
    }

    /**
     * @param  Collection<int, ConsumptionReading>  $samples
     */
    private function indexTotal(Collection $samples, ?ConsumptionReading $baseline): float
    {
        $total = 0.0;
        $previous = $baseline === null ? null : (float) $baseline->value;

        foreach ($samples as $sample) {
            $value = (float) $sample->value;

            if ($previous !== null) {
                $total += $value >= $previous ? $value - $previous : $value;
            }

            $previous = $value;
        }

        return $total;
    }

    /**
     * @param  Collection<int, ConsumptionReading>  $samples
     */
    private function windowHours(Collection $samples, Carbon $since, ?Carbon $until): float
    {
        $start = $this->baseline($since)?->sampled_at ?? $samples->first()->sampled_at;
        $end = $until === null ? $samples->last()->sampled_at : min($until, $samples->last()->sampled_at);

        return $start->diffInSeconds($end, true) / 3600;
    }

    private function ratePerHour(ConsumptionReading $from, ConsumptionReading $to): ?float
    {
        $hours = $from->sampled_at->diffInSeconds($to->sampled_at, true) / 3600;

        if ($hours <= 0) {
            return null;
        }

        $delta = (float) $to->value >= (float) $from->value ? (float) $to->value - (float) $from->value : (float) $to->value;

        return round($delta / $hours, 3);
    }
}
