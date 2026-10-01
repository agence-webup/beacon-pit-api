<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class ImageModuleDefinition implements ModuleDefinition
{
    public function key(): string
    {
        return 'image';
    }

    public function label(): string
    {
        return 'Image';
    }

    public function description(): string
    {
        return 'Réserve une image du stockage Laravel. L’aperçu montre le cadre, pas le fichier.';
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
            'path' => null,
            'fit' => 'contain',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'path' => ['nullable', 'string', 'max:512'],
            'fit' => ['required', 'string', Rule::in(['contain', 'cover', 'fill', 'none'])],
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
                'key' => 'path',
                'component' => FilamentFieldType::Text,
                'label' => 'Chemin',
                'helperText' => 'Chemin relatif dans le stockage Laravel. Laisser vide pour un cadre seul.',
            ],
            [
                'key' => 'fit',
                'component' => FilamentFieldType::Select,
                'label' => 'Ajustement',
                'required' => true,
                'default' => 'contain',
                'options' => [
                    'contain' => 'Contenir',
                    'cover' => 'Couvrir',
                    'fill' => 'Remplir',
                    'none' => 'Aucun',
                ],
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => 'Couleur du cadre',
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
        $path = $parameters['path'] ?? null;
        $fit = is_string($parameters['fit'] ?? null) ? $parameters['fit'] : 'contain';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';

        return [
            new ModuleElementBlueprint(
                elementType: ContentElementType::Image,
                positionX: 8,
                positionY: 4,
                width: 48,
                height: 24,
                color: $color,
                data: [
                    'source' => 'storage',
                    'path' => is_string($path) && $path !== '' ? $path : null,
                    'url' => null,
                    'fit' => $fit,
                    'opacity' => 1,
                ],
                sortOrder: 0,
            ),
        ];
    }
}
