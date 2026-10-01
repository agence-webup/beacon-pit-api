<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class PixelArtElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::PixelArt;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'source' => 'latest',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'source' => $this->optionalInRules(['latest']),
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
                'default' => 'latest',
                'options' => [
                    'latest' => 'Dernier dessin reçu',
                ],
            ],
        ];
    }
}
