<?php

namespace App\Filament\Widgets;

use App\Models\Display;
use App\Support\Display\DisplayAvailability;
use App\Support\Locale;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/**
 * Uptime of each panel over the last 24 hours or 7 days, with a strip showing when it was disconnected.
 */
class DisplayAvailabilityWidget extends Widget
{
    protected static ?int $sort = -4;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.display-availability';

    public string $period = '24h';

    public function updatedPeriod(): void
    {
        if (! array_key_exists($this->period, $this->periods())) {
            $this->period = '24h';
        }
    }

    /**
     * Label, window in hours and number of buckets of each period.
     *
     * @return array<string, array{label: string, hours: int, buckets: int, step: string}>
     */
    public function periods(): array
    {
        return [
            '24h' => ['label' => __('24 h'), 'hours' => 24, 'buckets' => 24, 'step' => __('1 h')],
            '7d' => ['label' => __('7 j'), 'hours' => 168, 'buckets' => 28, 'step' => __('6 h')],
        ];
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, step: string, from: string}
     */
    protected function getViewData(): array
    {
        $period = $this->periods()[$this->period] ?? $this->periods()['24h'];
        $to = now();
        $from = $to->copy()->subHours($period['hours']);
        $availability = new DisplayAvailability($from, $to, $period['buckets']);
        $width = $period['hours'] * 3600 / $period['buckets'];
        $timezone = config('app.display_timezone');

        $rows = Display::query()->orderBy('name')->get()->map(function (Display $display) use ($availability, $from, $width, $timezone): array {
            $result = $availability->for($display);

            return [
                'display' => $display,
                'uptime' => $result['uptime'],
                'buckets' => collect($result['buckets'])->map(fn (?float $ratio, int $index): array => [
                    'ratio' => $ratio,
                    'label' => $from->copy()->addSeconds((int) ($index * $width))->timezone($timezone)->format(Locale::localizeDate('d/m H:i')),
                ])->all(),
            ];
        });

        return ['rows' => $rows, 'step' => $period['step'], 'from' => $from->timezone($timezone)->format(Locale::localizeDate('d/m H:i'))];
    }
}
