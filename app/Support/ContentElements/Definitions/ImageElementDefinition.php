<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class ImageElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::Image;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'source' => 'storage',
            'path' => null,
            'url' => null,
            'fit' => 'contain',
            'opacity' => 1.0,
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'source' => $this->optionalInRules(['storage', 'url']),
            'path' => $this->optionalStringRules(512),
            'url' => ['nullable', 'string', 'max:2048', 'url'],
            'fit' => $this->optionalInRules(['contain', 'cover', 'fill', 'none']),
            'opacity' => $this->optionalOpacityRules(),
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
                'default' => 'storage',
                'options' => [
                    'storage' => 'Stockage Laravel',
                    'url' => 'URL externe',
                ],
            ],
            [
                'key' => 'path',
                'component' => FilamentFieldType::Text,
                'label' => 'Chemin',
                'helperText' => 'Chemin relatif lorsque la source est le stockage Laravel.',
            ],
            [
                'key' => 'url',
                'component' => FilamentFieldType::Text,
                'label' => 'URL',
                'helperText' => 'URL lorsque la source est externe.',
            ],
            [
                'key' => 'fit',
                'component' => FilamentFieldType::Select,
                'label' => 'Ajustement',
                'default' => 'contain',
                'options' => [
                    'contain' => 'Contenir',
                    'cover' => 'Couvrir',
                    'fill' => 'Remplir',
                    'none' => 'Aucun',
                ],
            ],
            [
                'key' => 'opacity',
                'component' => FilamentFieldType::Number,
                'label' => 'Opacité',
                'default' => 1.0,
                'min' => 0,
                'max' => 1,
                'step' => 0.05,
            ],
        ];
    }
}
