<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class WeatherModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return ContentType::Weather;
    }

    public function label(): string
    {
        return 'Météo';
    }

    public function description(): string
    {
        return 'Affiche la ville, la température et les conditions. Humidité, vent (km/h) et indice UV détaillent l’écran.';
    }

    public function contentType(): string
    {
        return ContentType::Weather;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'city' => 'TROYES',
            'show_temperature' => true,
            'show_conditions' => true,
            'show_humidity' => false,
            'show_wind' => false,
            'show_uv' => false,
            'temperature_format' => '{value}C',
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
            'show_temperature' => ['boolean'],
            'show_conditions' => ['boolean'],
            'show_humidity' => ['boolean'],
            'show_wind' => ['boolean'],
            'show_uv' => ['boolean'],
            'temperature_format' => ['required', 'string', Rule::in(['{value}C', '{value}°'])],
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
                'label' => 'Ville',
                'required' => true,
                'default' => 'TROYES',
                'helperText' => 'Libellé affiché et ville interrogée chez OpenWeather (ex. TROYES → Troyes,FR).',
            ],
            [
                'key' => 'temperature_format',
                'component' => FilamentFieldType::Select,
                'label' => 'Format de température',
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
                'label' => 'Température',
                'default' => true,
            ],
            [
                'key' => 'show_conditions',
                'component' => FilamentFieldType::Toggle,
                'label' => 'Conditions',
                'default' => true,
            ],
            [
                'key' => 'show_humidity',
                'component' => FilamentFieldType::Toggle,
                'label' => 'Humidité',
                'default' => false,
            ],
            [
                'key' => 'show_wind',
                'component' => FilamentFieldType::Toggle,
                'label' => 'Vent (km/h)',
                'default' => false,
            ],
            [
                'key' => 'show_uv',
                'component' => FilamentFieldType::Toggle,
                'label' => 'Indice UV',
                'default' => false,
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
        $color = $this->color($parameters);

        if ($this->usesCompactLayout($parameters)) {
            return $this->compactElements($parameters, $color);
        }

        return $this->layout->place($this->detailedLines($parameters), $color, align: 'left');
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function usesCompactLayout(array $parameters): bool
    {
        return ! $this->enabled($parameters, 'show_humidity')
            && ! $this->enabled($parameters, 'show_wind')
            && ! $this->enabled($parameters, 'show_uv');
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    private function compactElements(array $parameters, string $color): array
    {
        $elements = [];

        if ($this->enabled($parameters, 'show_conditions')) {
            $elements[] = $this->layout->icon('cloud', 2, 12, $color, 0);
        }

        $lines = [];

        if ($this->enabled($parameters, 'show_temperature')) {
            $lines[] = $this->metric('weather.temperature', $this->string($parameters, 'temperature_format', '{value}C'));
        }

        $lines[] = $this->cityLine($this->string($parameters, 'city', 'TROYES'));

        return [
            ...$elements,
            ...$this->layout->place(
                $lines,
                $color,
                align: 'left',
                x: $elements === [] ? 1 : 12,
                width: $elements === [] ? Panel::Width - 2 : 50,
                sortOffset: count($elements),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<array{source: string|null, format: string|null, text: string}>
     */
    private function detailedLines(array $parameters): array
    {
        $lines = [];

        if ($this->enabled($parameters, 'show_temperature')) {
            $lines[] = $this->metric('weather.temperature', $this->string($parameters, 'temperature_format', '{value}C'));
        }

        if ($this->enabled($parameters, 'show_conditions')) {
            $lines[] = $this->metric('weather.conditions', '{value}');
        }

        if ($this->enabled($parameters, 'show_humidity')) {
            $lines[] = $this->metric('weather.humidity', '{value}%');
        }

        if ($this->enabled($parameters, 'show_wind')) {
            $lines[] = $this->metric('weather.wind', '{value}KMH');
        }

        if ($this->enabled($parameters, 'show_uv')) {
            $lines[] = $this->metric('weather.uv', 'UV{value}');
        }

        if (count($lines) < 4) {
            $lines[] = $this->cityLine($this->string($parameters, 'city', 'TROYES'));
        }

        return array_slice($lines, 0, 4);
    }

    /**
     * @return array{source: string, format: string, text: string}
     */
    private function metric(string $source, string $format): array
    {
        return [
            'source' => $source,
            'format' => $format,
            'text' => '',
        ];
    }

    /**
     * @return array{source: null, format: null, text: string}
     */
    private function cityLine(string $text): array
    {
        return [
            'source' => null,
            'format' => null,
            'text' => $text,
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function enabled(array $parameters, string $key): bool
    {
        return filter_var($parameters[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function string(array $parameters, string $key, string $default): string
    {
        $value = $parameters[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function color(array $parameters): string
    {
        $color = $parameters['color'] ?? '#FFFFFF';

        return is_string($color) ? $color : '#FFFFFF';
    }
}
