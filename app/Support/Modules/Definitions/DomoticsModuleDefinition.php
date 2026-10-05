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
        return 'Domotique';
    }

    public function description(): string
    {
        return 'Affiche la température intérieure et la consommation instantanée.';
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
                'label' => 'Mesures affichées',
                'required' => true,
                'default' => ['temperature', 'consumption'],
                'options' => [
                    'temperature' => 'Température intérieure',
                    'humidity' => 'Humidité',
                    'consumption' => 'Consommation instantanée',
                ],
                'helperText' => 'Les mesures tiennent ensemble sur le panneau. « -- » s’affiche tant qu’aucune valeur récente n’a été reçue.',
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => 'Couleur',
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
        $lines = [];

        foreach (array_slice($metrics, 0, 4) as $metric) {
            if (! is_string($metric)) {
                continue;
            }

            $lines[] = [
                'source' => "domotics.{$metric}",
                'format' => match ($metric) {
                    'temperature' => '{value}°',
                    'humidity' => '{value}%',
                    'consumption' => '{value}W',
                    default => '{value}',
                },
                'text' => '',
            ];
        }

        return $this->layout->place($lines, $color, align: 'center', x: 0, width: 64);
    }
}
