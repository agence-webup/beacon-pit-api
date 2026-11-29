<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class DomoticsModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return ContentType::Domotics;
    }

    public function label(): string
    {
        return __('Domotique');
    }

    public function description(): string
    {
        return __('Affiche la température, l’humidité et la consommation électrique : valeur du moment, ou moyenne, minimum, maximum et cumul sur le jour, la semaine ou le mois.');
    }

    public function contentType(): string
    {
        return ContentType::Domotics;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'metrics' => ['temperature', 'consumption'],
            'period' => 'now',
            'stat' => 'avg',
            'temperature_unit' => 'c',
            'consumption_unit' => 'w',
            'show_unit' => true,
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'metrics' => ['required', 'array', 'min:1', 'max:4'],
            'metrics.*' => ['required', 'string', 'distinct', Rule::in(['temperature', 'humidity', 'consumption'])],
            'period' => ['sometimes', 'required', 'string', Rule::in(['now', 'today', 'week', 'month'])],
            'stat' => ['sometimes', 'required', 'string', Rule::in(['avg', 'min', 'max', 'total'])],
            'temperature_unit' => ['sometimes', 'required', 'string', Rule::in(['c', 'f'])],
            'consumption_unit' => ['sometimes', 'required', 'string', Rule::in(['w', 'kw'])],
            'show_unit' => ['sometimes', 'boolean'],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'metrics',
                'component' => FilamentFieldType::Select,
                'label' => __('Mesures affichées'),
                'required' => true,
                'default' => ['temperature', 'consumption'],
                'options' => [
                    'temperature' => __('Température intérieure'),
                    'humidity' => __('Humidité'),
                    'consumption' => __('Consommation instantanée'),
                ],
                'helperText' => __('Les mesures tiennent ensemble sur le panneau. « -- » s’affiche tant qu’aucune valeur récente n’a été reçue.'),
            ],
            [
                'key' => 'period',
                'component' => FilamentFieldType::Select,
                'label' => __('Période'),
                'required' => true,
                'default' => 'now',
                'options' => [
                    'now' => __('Instantanée'),
                    'today' => __('Aujourd’hui'),
                    'week' => __('Cette semaine'),
                    'month' => __('Ce mois'),
                ],
                'helperText' => __('Aujourd’hui, cette semaine (depuis lundi) et ce mois se calculent depuis l’historique reçu : rien ne s’affiche (« -- ») avant le premier envoi.'),
            ],
            [
                'key' => 'stat',
                'component' => FilamentFieldType::Select,
                'label' => __('Statistique'),
                'required' => true,
                'default' => 'avg',
                'options' => [
                    'avg' => __('Moyenne'),
                    'min' => __('Minimum'),
                    'max' => __('Maximum'),
                    'total' => __('Cumul (consommation, en kWh)'),
                ],
                'helperText' => __('Sans effet pour « Instantanée ». Le cumul ne concerne que la consommation : température et humidité affichent alors leur moyenne.'),
            ],
            [
                'key' => 'temperature_unit',
                'component' => FilamentFieldType::Select,
                'label' => __('Unité de température'),
                'required' => true,
                'default' => 'c',
                'options' => [
                    'c' => __('Degrés Celsius (°C)'),
                    'f' => __('Degrés Fahrenheit (°F)'),
                ],
            ],
            [
                'key' => 'consumption_unit',
                'component' => FilamentFieldType::Select,
                'label' => __('Unité de consommation'),
                'required' => true,
                'default' => 'w',
                'options' => [
                    'w' => __('Watts (W)'),
                    'kw' => __('Kilowatts (kW)'),
                ],
                'helperText' => __('Pour la puissance. Le cumul sur une période est toujours en kWh.'),
            ],
            [
                'key' => 'show_unit',
                'component' => FilamentFieldType::Toggle,
                'label' => __('Afficher l’unité'),
                'default' => true,
                'helperText' => __('Désactivé, seul le nombre est affiché (plus de place sur le panneau).'),
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur'),
                'required' => true,
                'default' => '#FFFFFF',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $metrics = is_array($parameters['metrics'] ?? null) ? $parameters['metrics'] : ['temperature', 'consumption'];
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $period = is_string($parameters['period'] ?? null) ? $parameters['period'] : 'now';
        $stat = is_string($parameters['stat'] ?? null) ? $parameters['stat'] : 'avg';
        $fahrenheit = ($parameters['temperature_unit'] ?? 'c') === 'f';
        $kilowatts = ($parameters['consumption_unit'] ?? 'w') === 'kw';
        $showUnit = (bool) ($parameters['show_unit'] ?? true);
        $lines = [];

        foreach (array_slice($metrics, 0, 4) as $metric) {
            if (! is_string($metric)) {
                continue;
            }

            $lines[] = [
                'source' => $this->source($metric, $period, $stat, $fahrenheit, $kilowatts),
                'format' => $this->format($metric, $period, $stat, $fahrenheit, $kilowatts, $showUnit),
                'text' => '',
            ];
        }

        return $this->layout->place($lines, $color, align: 'center', x: 0, width: 64);
    }

    /**
     * The preview source of a measure: the unit-less key for the present value in the default unit (kept for the
     * contents saved before the period and unit options), `domotics.{metric}.{period}.{stat}[.{unit}]` otherwise.
     */
    private function source(string $metric, string $period, string $stat, bool $fahrenheit, bool $kilowatts): string
    {
        $unit = match (true) {
            $metric === 'temperature' && $fahrenheit => '.f',
            $metric === 'consumption' && $kilowatts && ! ($period !== 'now' && $stat === 'total') => '.kw',
            default => '',
        };

        if ($period === 'now') {
            return $unit === '' ? "domotics.{$metric}" : "domotics.{$metric}.now.value{$unit}";
        }

        $stat = $metric !== 'consumption' && $stat === 'total' ? 'avg' : $stat;

        return "domotics.{$metric}.{$period}.{$stat}{$unit}";
    }

    private function format(string $metric, string $period, string $stat, bool $fahrenheit, bool $kilowatts, bool $showUnit): string
    {
        if (! $showUnit) {
            return '{value}';
        }

        return match ($metric) {
            'temperature' => $fahrenheit ? '{value}°F' : '{value}°',
            'humidity' => '{value}%',
            'consumption' => match (true) {
                $period !== 'now' && $stat === 'total' => '{value}kWh',
                $kilowatts => '{value}kW',
                default => '{value}W',
            },
            default => '{value}',
        };
    }
}
