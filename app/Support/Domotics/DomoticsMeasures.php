<?php

namespace App\Support\Domotics;

use App\Models\ConsumptionReading;
use App\Models\DomoticsReading;
use App\Support\Consumption\ConsumptionStats;
use App\Support\ConsumptionKind;
use App\Support\DomoticsMetric;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;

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
