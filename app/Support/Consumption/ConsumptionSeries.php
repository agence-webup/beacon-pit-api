<?php

namespace App\Support\Consumption;

use App\Models\ConsumptionReading;
use App\Support\ConsumptionKind;
use App\Support\ConsumptionMetric;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Average electric power, in kW, of each place over equal buckets of a window.
 *
 * Instant samples give the mean of their values; an index (a meter) gives the energy it gained in the bucket
 * divided by the bucket length, a drop being read as a reset. A bucket without a sample is null, and a place
 * whose unit is not a known electric unit is left out.
 */
final class ConsumptionSeries
{
    public function __construct(
        private readonly CarbonInterface $from,
        private readonly CarbonInterface $to,
        private readonly int $buckets,
    ) {}

    /**
     * A window of the given length ending at the close of the bucket that holds `$now`, so that buckets start on
     * round times (every hour for 24 buckets over a day) and their labels tell the truth.
     */
    public static function ending(CarbonInterface $now, int $hours, int $buckets): self
    {
        $width = intdiv($hours * 3600, $buckets);
        $end = $now->copy()->setTimestamp((intdiv($now->getTimestamp(), $width) + 1) * $width);

        return new self($end->copy()->subHours($hours), $end, $buckets);
    }

    /**
     * @return array<string, list<float|null>> the buckets of each place, by place name
     */
    public function perLocation(): array
    {
        $samples = ConsumptionReading::query()
            ->where('kind', ConsumptionKind::Electricity)
            ->where('sampled_at', '>=', $this->from)
            ->where('sampled_at', '<=', $this->to)
            ->orderBy('sampled_at')
            ->get(['location', 'metric', 'value', 'unit', 'samples_count', 'sampled_at']);

        $series = [];

        foreach ($samples->groupBy('location') as $location => $rows) {
            $values = $this->buckets($rows);

            if (array_filter($values, fn (?float $value): bool => $value !== null) !== []) {
                $series[(string) $location] = $values;
            }
        }

        ksort($series);

        return $series;
    }

    /**
     * The sum of every place, per bucket; null where no place has a value.
     *
     * @return list<float|null>
     */
    public function total(): array
    {
        $total = array_fill(0, $this->buckets, null);

        foreach ($this->perLocation() as $values) {
            foreach ($values as $index => $value) {
                if ($value !== null) {
                    $total[$index] = ($total[$index] ?? 0.0) + $value;
                }
            }
        }

        return $total;
    }

    /**
     * The start of each bucket.
     *
     * @return list<CarbonInterface>
     */
    public function starts(): array
    {
        $width = $this->width();

        return array_map(fn (int $index): CarbonInterface => $this->from->copy()->addSeconds((int) ($index * $width)), range(0, $this->buckets - 1));
    }

    /**
     * @param  Collection<int, ConsumptionReading>  $rows
     * @return list<float|null>
     */
    private function buckets(Collection $rows): array
    {
        $weighted = array_fill(0, $this->buckets, 0.0);
        $weights = array_fill(0, $this->buckets, 0);
        $energy = array_fill(0, $this->buckets, null);
        $previous = null;

        foreach ($rows as $row) {
            $index = $this->index($row->sampled_at);
            $value = (float) $row->value;

            if ($row->metric === ConsumptionMetric::Instant) {
                $kw = ElectricityUnits::toKw($value, $row->unit);

                if ($kw !== null) {
                    $weighted[$index] += $kw * $row->samples_count;
                    $weights[$index] += $row->samples_count;
                }

                continue;
            }

            if ($previous !== null) {
                $gained = ElectricityUnits::toKwh($value >= $previous ? $value - $previous : $value, $row->unit);
                $energy[$index] = $gained === null ? $energy[$index] : ($energy[$index] ?? 0.0) + $gained;
            }

            $previous = $value;
        }

        $hours = $this->width() / 3600;
        $values = [];

        for ($index = 0; $index < $this->buckets; $index++) {
            $values[] = match (true) {
                $weights[$index] > 0 => round($weighted[$index] / $weights[$index], 3),
                $energy[$index] !== null => round($energy[$index] / $hours, 3),
                default => null,
            };
        }

        return $values;
    }

    private function index(CarbonInterface $at): int
    {
        $offset = $at->getTimestamp() - $this->from->getTimestamp();

        return min($this->buckets - 1, max(0, (int) floor($offset / $this->width())));
    }

    private function width(): float
    {
        return ($this->to->getTimestamp() - $this->from->getTimestamp()) / $this->buckets;
    }
}
