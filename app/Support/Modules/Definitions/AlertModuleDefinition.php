<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class AlertModuleDefinition implements ModuleDefinition
{
    public function key(): string
    {
        return ContentType::Alert;
    }

    public function label(): string
    {
        return 'Alerte';
    }

    public function description(): string
    {
        return 'Affiche un message court, avec un niveau et un comportement pour le futur rendu.';
    }

    public function contentType(): string
    {
        return ContentType::Alert;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'message' => 'ALERTE',
            'level' => 'warning',
            'behavior' => 'static',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'message' => ['required', 'string', 'max:32'],
            'level' => ['required', 'string', Rule::in(['info', 'warning', 'critical'])],
            'behavior' => ['required', 'string', Rule::in(['static', 'blink'])],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'message',
                'component' => FilamentFieldType::Text,
                'label' => 'Message',
                'required' => true,
                'default' => 'ALERTE',
                'helperText' => 'Le texte trop long est coupé par le bord du panneau.',
            ],
            [
                'key' => 'level',
                'component' => FilamentFieldType::Select,
                'label' => 'Niveau',
                'required' => true,
                'default' => 'warning',
                'options' => [
                    'info' => 'Information',
                    'warning' => 'Avertissement',
                    'critical' => 'Critique',
                ],
            ],
            [
                'key' => 'behavior',
                'component' => FilamentFieldType::Select,
                'label' => 'Comportement',
                'required' => true,
                'default' => 'static',
                'options' => [
                    'static' => 'Fixe',
                    'blink' => 'Clignotement',
                ],
                'helperText' => 'Le clignotement sera appliqué par le renderer. L’aperçu montre une image fixe.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $message = is_string($parameters['message'] ?? null) ? $parameters['message'] : 'ALERTE';
        $level = is_string($parameters['level'] ?? null) ? $parameters['level'] : 'warning';
        $color = match ($level) {
            'info' => '#00AAFF',
            'critical' => '#FF0000',
            default => '#FFAA00',
        };

        return [
            new ModuleElementBlueprint(
                elementType: ContentElementType::Rectangle,
                positionX: 0,
                positionY: 0,
                width: Panel::Width,
                height: 2,
                color: $color,
                data: [
                    'color' => $color,
                    'filled' => true,
                    'thickness' => 1,
                ],
                sortOrder: 0,
            ),
            new ModuleElementBlueprint(
                elementType: ContentElementType::Text,
                positionX: 0,
                positionY: 8,
                width: Panel::Width,
                height: Panel::LineBox,
                color: $color,
                data: [
                    'text' => $message,
                    'source' => null,
                    'format' => null,
                    'size' => Panel::LineBox,
                    'align' => 'center',
                    'color' => $color,
                ],
                sortOrder: 1,
            ),
        ];
    }
}
