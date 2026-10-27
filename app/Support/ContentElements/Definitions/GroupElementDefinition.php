<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class GroupElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::Group;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'children' => [],
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'children' => ['nullable', 'array'],
            'children.*' => ['array'],
            'children.*.element_type' => ['required_with:children.*', 'string', 'max:32'],
            'children.*.position_x' => ['nullable', 'integer', 'min:0'],
            'children.*.position_y' => ['nullable', 'integer', 'min:0'],
            'children.*.width' => ['nullable', 'integer', 'min:1'],
            'children.*.height' => ['nullable', 'integer', 'min:1'],
            'children.*.data' => ['nullable', 'array'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'children',
                'component' => FilamentFieldType::Repeater,
                'label' => __('Éléments enfants'),
                'helperText' => __('Structure compacte pour regrouper des éléments (sans persistance séparée pour l’instant).'),
                'schema' => [
                    [
                        'key' => 'element_type',
                        'component' => FilamentFieldType::Select,
                        'label' => __('Type'),
                        'required' => true,
                        'options' => ContentElementType::labels(),
                    ],
                    [
                        'key' => 'position_x',
                        'component' => FilamentFieldType::Number,
                        'label' => __('Position X'),
                        'min' => 0,
                    ],
                    [
                        'key' => 'position_y',
                        'component' => FilamentFieldType::Number,
                        'label' => __('Position Y'),
                        'min' => 0,
                    ],
                    [
                        'key' => 'width',
                        'component' => FilamentFieldType::Number,
                        'label' => __('Largeur'),
                        'min' => 1,
                    ],
                    [
                        'key' => 'height',
                        'component' => FilamentFieldType::Number,
                        'label' => __('Hauteur'),
                        'min' => 1,
                    ],
                    [
                        'key' => 'data',
                        'component' => FilamentFieldType::KeyValue,
                        'label' => __('Données'),
                    ],
                ],
            ],
        ];
    }
}
