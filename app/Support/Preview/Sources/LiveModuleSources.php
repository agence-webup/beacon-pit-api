<?php

namespace App\Support\Preview\Sources;

use App\Models\Order;
use App\Support\Domotics\DomoticsMeasures;
use App\Support\Preview\Contracts\PreviewSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The preview sources of the Orders and Domotics modules, backed by the data the senders push.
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
            new LivePreviewSource('domotics.temperature', fn (CarbonInterface $at): ?string => $this->number($measures->temperature($at), 1)),
            new LivePreviewSource('domotics.humidity', fn (CarbonInterface $at): ?string => $this->number($measures->humidity($at), 0)),
            new LivePreviewSource('domotics.consumption', fn (CarbonInterface $at): ?string => $this->number($measures->consumption($at), 0)),
        ];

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

    private function number(?float $value, int $decimals): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = number_format($value, $decimals, '.', '');

        return $text === '-0' ? '0' : $text;
    }
}
