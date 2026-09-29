<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class EventModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return ContentType::Event;
    }

    public function label(): string
    {
        return 'Événements';
    }

    public function description(): string
    {
        return 'Affiche les prochains événements d’une source, sans calendrier externe pour l’instant.';
    }

    public function contentType(): string
    {
        return ContentType::Event;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'source' => 'calendar',
            'count' => 2,
            'format' => 'time_title',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'source' => ['required', 'string', Rule::in(['calendar', 'manual'])],
            'count' => ['required', 'integer', 'min:1', 'max:3'],
            'format' => ['required', 'string', Rule::in(['title', 'time_title'])],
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
                'key' => 'source',
                'component' => FilamentFieldType::Select,
                'label' => 'Source',
                'required' => true,
                'default' => 'calendar',
                'options' => [
                    'calendar' => 'Calendrier',
                    'manual' => 'Saisie manuelle',
                ],
                'helperText' => 'Identifiant de la future source. L’aperçu utilise des événements d’exemple.',
            ],
            [
                'key' => 'count',
                'component' => FilamentFieldType::Number,
                'label' => 'Nombre d’événements',
                'required' => true,
                'default' => 2,
                'min' => 1,
                'max' => 3,
            ],
            [
                'key' => 'format',
                'component' => FilamentFieldType::Select,
                'label' => 'Format',
                'required' => true,
                'default' => 'time_title',
                'options' => [
                    'title' => 'Titre',
                    'time_title' => 'Heure et titre',
                ],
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
        $count = max(1, min(3, (int) ($parameters['count'] ?? 2)));
        $format = is_string($parameters['format'] ?? null) ? $parameters['format'] : 'time_title';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $lines = [];

        for ($index = 1; $index <= $count; $index++) {
            if ($format === 'time_title') {
                $lines[] = [
                    'source' => "event.{$index}.time",
                    'format' => '{value}',
                    'text' => '',
                ];
            }

            $lines[] = [
                'source' => "event.{$index}.title",
                'format' => '{value}',
                'text' => '',
            ];

            if (count($lines) >= 4) {
                break;
            }
        }

        return $this->layout->place(array_slice($lines, 0, 4), $color, align: 'left');
    }
}
