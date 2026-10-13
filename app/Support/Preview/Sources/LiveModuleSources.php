<?php

namespace App\Support\Preview\Sources;

use App\Models\Order;
use App\Support\Domotics\DomoticsMeasures;
use App\Support\DomoticsMetric;
use App\Support\Preview\Contracts\PreviewSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The preview sources of the Orders and Domotics modules (domotics keys: `domotics.{metric}.{period}.{stat}[.{unit}]`), backed by the data the senders push.
 */
final class LiveModuleSources
{
    /**
     * @return list<PreviewSource>
     */
    public function sources(): array
    {
        $measures = new DomoticsMeasures;
        $sources = [
            // Present values (the unit-less keys predate the period and unit options and stay valid).
            new LivePreviewSource('domotics.temperature', fn (CarbonInterface $at): ?string => $this->number($measures->temperature($at), 1)),
            new LivePreviewSource('domotics.humidity', fn (CarbonInterface $at): ?string => $this->number($measures->humidity($at), 0)),
            new LivePreviewSource('domotics.consumption', fn (CarbonInterface $at): ?string => $this->number($measures->consumption($at), 0)),
            new LivePreviewSource('domotics.temperature.now.value.f', fn (CarbonInterface $at): ?string => $this->number($this->fahrenheit($measures->temperature($at)), 1)),
            new LivePreviewSource('domotics.consumption.now.value.kw', fn (CarbonInterface $at): ?string => $this->number($this->kilo($measures->consumption($at)), 2)),
        ];

        foreach (['today', 'week', 'month'] as $period) {
            foreach (['avg', 'min', 'max'] as $stat) {
                $sources[] = new LivePreviewSource("domotics.temperature.{$period}.{$stat}", fn (CarbonInterface $at): ?string => $this->number($measures->history(DomoticsMetric::Temperature, $period, $stat, $at), 1));
                $sources[] = new LivePreviewSource("domotics.temperature.{$period}.{$stat}.f", fn (CarbonInterface $at): ?string => $this->number($this->fahrenheit($measures->history(DomoticsMetric::Temperature, $period, $stat, $at)), 1));
                $sources[] = new LivePreviewSource("domotics.humidity.{$period}.{$stat}", fn (CarbonInterface $at): ?string => $this->number($measures->history(DomoticsMetric::Humidity, $period, $stat, $at), 0));
            }

            $watts = [
                'avg' => fn (CarbonInterface $at): ?float => $measures->consumptionAverage($period, $at),
                'min' => fn (CarbonInterface $at): ?float => $measures->consumptionExtreme($period, 'min', $at),
                'max' => fn (CarbonInterface $at): ?float => $measures->consumptionExtreme($period, 'max', $at),
            ];

            foreach ($watts as $stat => $value) {
                $sources[] = new LivePreviewSource("domotics.consumption.{$period}.{$stat}", fn (CarbonInterface $at): ?string => $this->number($value($at), 0));
                $sources[] = new LivePreviewSource("domotics.consumption.{$period}.{$stat}.kw", fn (CarbonInterface $at): ?string => $this->number($this->kilo($value($at)), 2));
            }

            $sources[] = new LivePreviewSource("domotics.consumption.{$period}.total", fn (CarbonInterface $at): ?string => $this->number($measures->consumptionTotal($period, $at), 1));
        }

        foreach (['today', 'week', 'month'] as $period) {
            $sources[] = new LivePreviewSource("stats.orders.{$period}.count", fn (CarbonInterface $at): string => (string) $this->orders($period, $at)->count());
            $sources[] = new LivePreviewSource("stats.orders.{$period}.amount", fn (CarbonInterface $at): string => (string) round((float) $this->orders($period, $at)->sum('amount')));
        }

        return $sources;
    }

    /**
     * The orders placed since the start of the day, week (Monday) or month, in the display timezone.
     *
     * @return Builder<Order>
     */
    private function orders(string $period, CarbonInterface $at)
    {
        $local = $at->copy()->setTimezone(config('app.display_timezone'));
        $since = match ($period) {
            'week' => $local->startOfWeek(),
            'month' => $local->startOfMonth(),
            default => $local->startOfDay(),
        };

        return Order::query()
            ->where('ordered_at', '>=', $since->setTimezone(config('app.timezone')))
            ->where('ordered_at', '<=', $at->copy()->setTimezone(config('app.timezone')));
    }

    private function fahrenheit(?float $celsius): ?float
    {
        return $celsius === null ? null : $celsius * 9 / 5 + 32;
    }

    private function kilo(?float $watts): ?float
    {
        return $watts === null ? null : $watts / 1000;
    }

    private function number(?float $value, int $decimals): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = number_format($value, $decimals, '.', '');

        return $text === '-0' ? '0' : $text;
    }
}
