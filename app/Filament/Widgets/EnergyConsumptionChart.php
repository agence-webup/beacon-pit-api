<?php

namespace App\Filament\Widgets;

use App\Models\ConsumptionReading;
use App\Support\Consumption\ConsumptionSeries;
use App\Support\ConsumptionKind;
use App\Support\Locale;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Electric power of each place over the last 24 hours, 7 days or 30 days, in kW.
 */
class EnergyConsumptionChart extends ChartWidget
{
    protected static ?int $sort = -3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected ?string $maxHeight = '300px';

    public ?string $filter = '24h';

    /** Colors of the lines, one per place, repeated beyond that. */
    private const Colors = ['#f59e0b', '#3b82f6', '#10b981', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];

    public function getHeading(): string|Htmlable|null
    {
        return __('Consommation électrique (kW)');
    }

    public static function canView(): bool
    {
        return ConsumptionReading::query()->where('kind', ConsumptionKind::Electricity)->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function getFilters(): array
    {
        return [
            '24h' => __('24 dernières heures'),
            '7d' => __('7 derniers jours'),
            '30d' => __('30 derniers jours'),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        [$hours, $buckets, $format] = match ($this->filter) {
            '7d' => [168, 28, Locale::localizeDate('d/m H\h')],
            '30d' => [720, 30, Locale::localizeDate('d/m')],
            default => [24, 24, 'H\h'],
        };

        $series = ConsumptionSeries::ending(now(), $hours, $buckets);
        $timezone = config('app.display_timezone');
        $datasets = [];

        foreach (array_keys($perLocation = $series->perLocation()) as $index => $location) {
            $color = self::Colors[$index % count(self::Colors)];
            // A line needs two points: a place with a single value on the period is drawn as a dot, or it would not show.
            $isSinglePoint = count(array_filter($perLocation[$location], fn (?float $value): bool => $value !== null)) === 1;
            $datasets[] = [
                'label' => $location,
                'data' => $perLocation[$location],
                'borderColor' => $color,
                'backgroundColor' => $color.'22',
                'tension' => 0.3,
                'pointRadius' => $isSinglePoint ? 4 : 0,
                'spanGaps' => true,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => array_map(fn ($start): string => $start->copy()->timezone($timezone)->format($format), $series->starts()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => ['y' => ['beginAtZero' => true]],
            'interaction' => ['mode' => 'index', 'intersect' => false],
        ];
    }
}
