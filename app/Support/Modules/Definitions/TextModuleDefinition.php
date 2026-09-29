<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class TextModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return 'text';
    }

    public function label(): string
    {
        return 'Texte';
    }

    public function description(): string
    {
        return 'Affiche un texte court, centré ou aligné en haut ou en bas du panneau.';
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
            'message' => 'BONJOUR',
            'layout' => 'center',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'message' => ['required', 'string', 'max:32'],
            'layout' => ['required', 'string', Rule::in(['center', 'top', 'bottom'])],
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
                'key' => 'message',
                'component' => FilamentFieldType::Text,
                'label' => 'Texte',
                'required' => true,
                'default' => 'BONJOUR',
            ],
            [
                'key' => 'layout',
                'component' => FilamentFieldType::Select,
                'label' => 'Disposition',
                'required' => true,
                'default' => 'center',
                'options' => [
                    'center' => 'Centré',
                    'top' => 'Haut',
                    'bottom' => 'Bas',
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
        $message = is_string($parameters['message'] ?? null) ? $parameters['message'] : 'BONJOUR';
        $layout = is_string($parameters['layout'] ?? null) ? $parameters['layout'] : 'center';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $anchor = match ($layout) {
            'top' => 'top',
            'bottom' => 'bottom',
            default => 'middle',
        };

        return $this->layout->place([
            [
                'text' => $message,
                'source' => null,
                'format' => null,
            ],
        ], $color, anchor: $anchor, align: 'center', x: 0, width: 64);
    }
}
