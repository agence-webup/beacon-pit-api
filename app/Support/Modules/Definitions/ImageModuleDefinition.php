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
        return __('Image');
    }

    public function description(): string
    {
        return __('Affiche une image téléversée, convertie en pixels pour le panneau 64×32. Sans fichier, un cadre marque la place de l’image.');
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
            'rotation' => 0,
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
            'rotation' => ['nullable', 'integer', Rule::in([0, 90, 180, 270])],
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
                'component' => FilamentFieldType::File,
                'label' => __('Image'),
                'column' => 'left',
                'helperText' => __('PNG, JPEG, GIF ou WebP, 2 Mo maximum. Elle est réduite au format du panneau.'),
            ],
            [
                'key' => 'rotation',
                'column' => 'right',
                'component' => FilamentFieldType::Rotation,
                'label' => __('Rotation'),
                'default' => 0,
            ],
            [
                'key' => 'fit',
                'column' => 'right',
                'component' => FilamentFieldType::Select,
                'label' => __('Ajustement'),
                'required' => true,
                'default' => 'contain',
                'options' => [
                    'contain' => __('Contenir (image entière)'),
                    'cover' => __('Couvrir (rogner pour remplir)'),
                    'fill' => __('Remplir (étirer)'),
                    'none' => __('Taille réelle (centrée)'),
                ],
            ],
            [
                'key' => 'color',
                'column' => 'right',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur du cadre'),
                'helperText' => __('Utilisée seulement tant qu’aucune image n’est choisie.'),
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
        $rotation = in_array($parameters['rotation'] ?? 0, [90, 180, 270], true) ? $parameters['rotation'] : 0;
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';

        // A chosen picture uses the whole panel; without one, a frame marks where it will go.
        $hasPicture = is_string($path) && $path !== '';

        return [
            new ModuleElementBlueprint(
                elementType: ContentElementType::Image,
                positionX: $hasPicture ? 0 : 8,
                positionY: $hasPicture ? 0 : 4,
                width: $hasPicture ? 64 : 48,
                height: $hasPicture ? 32 : 24,
                color: $color,
                data: [
                    'source' => 'storage',
                    'path' => is_string($path) && $path !== '' ? $path : null,
                    'url' => null,
                    'fit' => $fit,
                    'rotation' => $rotation,
                    'opacity' => 1,
                ],
                sortOrder: 0,
            ),
        ];
    }
}
