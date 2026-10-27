<?php

namespace App\Filament\Widgets;

use App\Models\ConsumptionReading;
use App\Models\DomoticsReading;
use App\Support\Consumption\ConsumptionSeries;
use App\Support\Consumption\ConsumptionStats;
use App\Support\Consumption\ElectricityUnits;
use App\Support\ConsumptionKind;
use App\Support\Domotics\DomoticsMeasures;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Electricity and home climate at a glance: current power, energy used today, mean temperature and humidity.
 */
class EnergyStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -6;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return ConsumptionReading::query()->where('kind', ConsumptionKind::Electricity)->exists()
            || DomoticsReading::query()->exists();
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $measures = new DomoticsMeasures;
        $temperature = $measures->temperature(now());
        $humidity = $measures->humidity(now());

        return [
            $this->power($measures->consumption(now())),
            $this->today(),
            Stat::make(__('Température moyenne'), $temperature === null ? '—' : number_format($temperature, 1, ',', ' ').' °C')
                ->description($temperature === null ? __('Aucune mesure récente') : __('Moyenne des lieux actifs'))
                ->descriptionIcon('heroicon-m-sun')
                ->color($temperature === null ? 'gray' : 'primary'),
            Stat::make(__('Humidité moyenne'), $humidity === null ? '—' : number_format($humidity, 0, ',', ' ').' %')
                ->description($humidity === null ? __('Aucune mesure récente') : __('Moyenne des lieux actifs'))
                ->descriptionIcon('heroicon-m-cloud')
                ->color($humidity === null ? 'gray' : 'primary'),
        ];
    }

    private function power(?float $watts): Stat
    {
        $hourly = ConsumptionSeries::ending(now(), 24, 24)->total();

        return Stat::make(__('Puissance actuelle'), $watts === null ? '—' : self::formatPower($watts))
            ->description($watts === null ? __('Aucune mesure récente') : __('Somme des lieux (24 h en courbe)'))
            ->descriptionIcon('heroicon-m-bolt')
            ->chart(array_map(fn (?float $kw): float => $kw ?? 0.0, $hourly))
            ->color($watts === null ? 'gray' : 'warning');
    }

    private function today(): Stat
    {
        $since = now(config('app.display_timezone'))->startOfDay()->setTimezone(config('app.timezone'));
        $total = null;

        foreach (ConsumptionReading::query()->where('kind', ConsumptionKind::Electricity)->distinct()->pluck('location') as $location) {
            $stats = new ConsumptionStats($location, ConsumptionKind::Electricity);
            $kwh = ElectricityUnits::toKwh($stats->cumulative($since), $stats->cumulativeUnit());

            if ($kwh !== null) {
                $total = ($total ?? 0.0) + $kwh;
            }
        }

        return Stat::make(__('Consommation aujourd’hui'), $total === null ? '—' : number_format($total, 1, ',', ' ').' kWh')
            ->description($total === null ? __('Aucune mesure aujourd’hui') : __('Depuis minuit, tous lieux'))
            ->descriptionIcon('heroicon-m-chart-bar')
            ->color($total === null ? 'gray' : 'primary');
    }

    private static function formatPower(float $watts): string
    {
        return $watts >= 1000
            ? number_format($watts / 1000, 2, ',', ' ').' kW'
            : number_format($watts, 0, ',', ' ').' W';
    }
}
