<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class RectangleElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::Rectangle;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'color' => '#FFFFFF',
            'filled' => true,
            'thickness' => 1,
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'color' => $this->optionalHexColorRules(),
            'filled' => ['nullable', 'boolean'],
            'thickness' => ['nullable', 'integer', 'min:1', 'max:32'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur'),
                'default' => '#FFFFFF',
            ],
            [
                'key' => 'filled',
                'component' => FilamentFieldType::Toggle,
                'label' => __('Rempli'),
                'default' => true,
            ],
            [
                'key' => 'thickness',
                'component' => FilamentFieldType::Number,
                'label' => __('Épaisseur'),
                'default' => 1,
                'min' => 1,
                'max' => 32,
                'helperText' => __('Utilisé lorsque le rectangle n’est pas rempli.'),
            ],
        ];
    }
}
