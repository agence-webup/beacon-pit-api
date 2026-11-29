<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class PixelElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::Pixel;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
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
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur'),
                'default' => '#FFFFFF',
            ],
        ];
    }
}
