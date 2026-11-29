<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class IconElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::Icon;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'icon' => null,
            'size' => 8,
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'icon' => $this->optionalStringRules(128),
            'size' => $this->optionalPositiveIntegerRules(),
            'color' => $this->optionalHexColorRules(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'icon',
                'component' => FilamentFieldType::Text,
                'label' => __('Icône'),
                'required' => true,
                'helperText' => __('Nom ou identifiant d’icône rasterisée côté Laravel.'),
            ],
            [
                'key' => 'size',
                'component' => FilamentFieldType::Number,
                'label' => __('Taille'),
                'default' => 8,
                'min' => 1,
                'max' => 64,
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur'),
                'default' => '#FFFFFF',
            ],
        ];
    }
}
