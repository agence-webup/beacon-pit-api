<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use Illuminate\Contracts\Validation\ValidationRule;

final class ClockWeatherModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return 'clock-weather';
    }

    public function label(): string
    {
        return 'Horloge et météo';
    }

    public function description(): string
    {
        return 'Compose l’heure, la température et la ville sur un seul écran.';
    }

    public function contentType(): string
    {
        return ContentType::Drawing;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'city' => 'REIMS',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'city' => ['required', 'string', 'max:16'],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'city',
                'component' => FilamentFieldType::Text,
                'label' => 'Ville',
                'required' => true,
                'default' => 'REIMS',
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
        $city = is_string($parameters['city'] ?? null) ? $parameters['city'] : 'REIMS';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';

        return $this->layout->place([
            [
                'source' => 'datetime.time',
                'format' => 'H:i',
                'text' => '',
            ],
            [
                'source' => 'weather.temperature',
                'format' => '{value}C',
                'text' => '',
            ],
            [
                'source' => null,
                'format' => null,
                'text' => $city,
            ],
        ], $color, align: 'center', x: 0, width: 64);
    }
}
