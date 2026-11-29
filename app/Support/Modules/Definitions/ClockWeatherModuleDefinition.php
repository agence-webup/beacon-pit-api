<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class ClockWeatherModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return 'clock-weather';
    }

    public function label(): string
    {
        return __('Horloge et météo');
    }

    public function description(): string
    {
        return __('Compose l’heure, la température et la ville sur un seul écran.');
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
            'city' => 'TROYES',
            'time_format' => 'H:i',
            'temperature_format' => '{value}C',
            'show_temperature' => true,
            'show_city' => true,
            'show_conditions' => false,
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
            'time_format' => ['required', 'string', Rule::in(['H:i', 'H:i:s'])],
            'temperature_format' => ['required', 'string', Rule::in(['{value}C', '{value}°'])],
            'show_temperature' => ['boolean'],
            'show_city' => ['boolean'],
            'show_conditions' => ['boolean'],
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
                'key' => 'city',
                'component' => FilamentFieldType::Text,
                'label' => __('Ville'),
                'required' => true,
                'default' => 'TROYES',
            ],
            [
                'key' => 'time_format',
                'component' => FilamentFieldType::Select,
                'label' => __('Format de l’heure'),
                'required' => true,
                'default' => 'H:i',
                'options' => [
                    'H:i' => '14:30',
                    'H:i:s' => '14:30:45',
                ],
            ],
            [
                'key' => 'temperature_format',
                'component' => FilamentFieldType::Select,
                'label' => __('Format de température'),
                'required' => true,
                'default' => '{value}C',
                'options' => [
                    '{value}C' => '18C',
                    '{value}°' => '18°',
                ],
            ],
            [
                'key' => 'show_temperature',
                'component' => FilamentFieldType::Toggle,
                'label' => __('Afficher la température'),
                'default' => true,
            ],
            [
                'key' => 'show_city',
                'component' => FilamentFieldType::Toggle,
                'label' => __('Afficher la ville'),
                'default' => true,
            ],
            [
                'key' => 'show_conditions',
                'component' => FilamentFieldType::Toggle,
                'label' => __('Afficher les conditions'),
                'default' => false,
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
        $city = is_string($parameters['city'] ?? null) && $parameters['city'] !== '' ? $parameters['city'] : 'TROYES';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $timeFormat = is_string($parameters['time_format'] ?? null) ? $parameters['time_format'] : 'H:i';
        $temperatureFormat = is_string($parameters['temperature_format'] ?? null) ? $parameters['temperature_format'] : '{value}C';
        $lines = [
            [
                'source' => 'datetime.time',
                'format' => $timeFormat,
                'text' => '',
            ],
        ];

        if ($this->enabled($parameters, 'show_temperature', true)) {
            $lines[] = [
                'source' => 'weather.temperature',
                'format' => $temperatureFormat,
                'text' => '',
            ];
        }

        if ($this->enabled($parameters, 'show_conditions')) {
            $lines[] = [
                'source' => 'weather.conditions',
                'format' => '{value}',
                'text' => '',
            ];
        }

        if ($this->enabled($parameters, 'show_city', true)) {
            $lines[] = [
                'source' => null,
                'format' => null,
                'text' => $city,
            ];
        }

        return $this->layout->place($lines, $color, align: 'center', x: 0, width: 64);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function enabled(array $parameters, string $key, bool $default = false): bool
    {
        if (! array_key_exists($key, $parameters)) {
            return $default;
        }

        return filter_var($parameters[$key], FILTER_VALIDATE_BOOLEAN);
    }
}
