<?php

namespace App\Support\Domotics;

use App\Models\ConsumptionReading;
use App\Models\DomoticsReading;
use App\Models\DomoticsSample;
use App\Support\Consumption\ConsumptionStats;
use App\Support\Consumption\ElectricityUnits;
use App\Support\ConsumptionKind;
use App\Support\DomoticsMetric;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the Domotics module shows, from the data the senders pushed: every value is "now", so a measure
 * not reported within `senders.domotics.fresh_minutes` counts as unknown (null).
 */
final class DomoticsMeasures
{
    /** Average over the places that reported recently, in °C. */
    public function temperature(CarbonInterface $at): ?float
    {
        return $this->average(DomoticsMetric::Temperature, $at);
    }

    /** Average over the places that reported recently, in %. */
    public function humidity(CarbonInterface $at): ?float
    {
        return $this->average(DomoticsMetric::Humidity, $at);
    }

    /**
     * Electric power in W, summed over the places that reported recently. A place whose unit is not a known
     * power unit is left out rather than guessed.
     */
    public function consumption(CarbonInterface $at): ?float
    {
        $locations = ConsumptionReading::query()
            ->where('kind', ConsumptionKind::Electricity)
            ->where('sampled_at', '>=', $this->since($at))
            ->where('sampled_at', '<=', $at->copy()->setTimezone(config('app.timezone')))
            ->distinct()
            ->pluck('location');

        $total = null;

        foreach ($locations as $location) {
            $stats = new ConsumptionStats($location, ConsumptionKind::Electricity);
            $watts = $this->toWatts($stats->instant(), $stats->unit());

            if ($watts !== null) {
                $total = ($total ?? 0.0) + $watts;
            }
        }

        return $total;
    }

    /**
     * Temperature or humidity over the day, week (from Monday) or month so far, from the stored history:
     * `avg` is the mean of the samples, `min` and `max` the extreme values reached. Null when nothing was recorded.
     */
    public function history(string $metric, string $period, string $stat, CarbonInterface $at): ?float
    {
        $samples = DomoticsSample::query()
            ->where('metric', $metric)
            ->where('sampled_at', '>=', $this->periodStart($period, $at))
            ->where('sampled_at', '<=', $this->clock($at));

        $value = match ($stat) {
            'min' => $samples->min('min_value'),
            'max' => $samples->max('max_value'),
            default => $samples->sum('samples_count') > 0
                ? (float) $samples->sum(DB::raw('value * samples_count')) / (float) $samples->sum('samples_count')
                : null,
        };

        return $value === null ? null : round((float) $value, 1);
    }

    /**
     * Mean electric power in W over the period, summed over the places. A place with an unknown unit is left out.
     */
    public function consumptionAverage(string $period, CarbonInterface $at): ?float
    {
        $since = $this->periodStart($period, $at);
        $until = $this->clock($at);
        $total = null;

        foreach ($this->consumptionLocations($since, $until) as $location) {
            $stats = new ConsumptionStats($location, ConsumptionKind::Electricity);
            $watts = $this->toWatts($stats->average($since, $until), $stats->unit());

            if ($watts !== null) {
                $total = ($total ?? 0.0) + $watts;
            }
        }

        return $total;
    }

    /**
     * Electric energy in kWh used over the period, summed over the places. A place with an unknown unit is left out.
     */
    public function consumptionTotal(string $period, CarbonInterface $at): ?float
    {
        $since = $this->periodStart($period, $at);
        $until = $this->clock($at);
        $total = null;

        foreach ($this->consumptionLocations($since, $until) as $location) {
            $stats = new ConsumptionStats($location, ConsumptionKind::Electricity);
            $kwh = ElectricityUnits::toKwh($stats->cumulative($since, $until), $stats->cumulativeUnit());

            if ($kwh !== null) {
                $total = ($total ?? 0.0) + $kwh;
            }
        }

        return $total;
    }

    /**
     * Lowest or highest total power in W (all places together, sample by sample) over the period.
     * Only instantaneous samples in W or kW are used.
     */
    public function consumptionExtreme(string $period, string $stat, CarbonInterface $at): ?float
    {
        $totals = ConsumptionReading::query()
            ->where('kind', ConsumptionKind::Electricity)
            ->where('metric', 'instant')
            ->where('sampled_at', '>=', $this->periodStart($period, $at))
            ->where('sampled_at', '<=', $this->clock($at))
            ->groupBy('sampled_at')
            ->selectRaw("SUM(CASE LOWER(TRIM(unit)) WHEN 'w' THEN value WHEN 'kw' THEN value * 1000 END) AS watts")
            ->pluck('watts')
            ->filter(fn ($watts): bool => $watts !== null);

        if ($totals->isEmpty()) {
            return null;
        }

        return round((float) ($stat === 'min' ? $totals->min() : $totals->max()), 1);
    }

    /**
     * @return Collection<int, string>
     */
    private function consumptionLocations(CarbonInterface $since, CarbonInterface $until)
    {
        return ConsumptionReading::query()
            ->where('kind', ConsumptionKind::Electricity)
            ->where('sampled_at', '>=', $since)
            ->where('sampled_at', '<=', $until)
            ->distinct()
            ->pluck('location');
    }

    /**
     * The start of the day, week (Monday) or month containing `$at`, in the display timezone.
     */
    private function periodStart(string $period, CarbonInterface $at): Carbon
    {
        $local = Carbon::instance($at)->setTimezone(config('app.display_timezone'));
        $start = match ($period) {
            'week' => $local->startOfWeek(),
            'month' => $local->startOfMonth(),
            default => $local->startOfDay(),
        };

        return $start->setTimezone(config('app.timezone'));
    }

    private function clock(CarbonInterface $at): Carbon
    {
        return Carbon::instance($at)->setTimezone(config('app.timezone'));
    }

    private function average(string $metric, CarbonInterface $at): ?float
    {
        $values = DomoticsReading::query()
            ->where('metric', $metric)
            ->where('measured_at', '>=', $this->since($at))
            ->pluck('value');

        return $values->isEmpty() ? null : round((float) $values->avg(), 1);
    }

    private function since(CarbonInterface $at): CarbonInterface
    {
        return $at->copy()
            ->setTimezone(config('app.timezone'))
            ->subMinutes(max(1, (int) Settings::get('domotics.fresh_minutes')));
    }

    /**
     * W and Wh/h are already watts; kW and kWh/h (a meter index in kWh read as a rate) are thousands of them.
     */
    private function toWatts(?float $value, ?string $unit): ?float
    {
        if ($value === null || $unit === null) {
            return null;
        }

        return match (strtolower(trim($unit))) {
            'w', 'wh/h' => $value,
            'kw', 'kwh/h' => $value * 1000,
            default => null,
        };
    }
}
