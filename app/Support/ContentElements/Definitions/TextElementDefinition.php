<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class TextElementDefinition extends AbstractContentElementDefinition
{
    public function type(): string
    {
        return ContentElementType::Text;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return [
            'text' => '',
            'source' => null,
            'format' => null,
            'font' => null,
            'size' => 8,
            'align' => 'left',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'text' => $this->optionalStringRules(1024),
            'source' => $this->optionalStringRules(255),
            'format' => $this->optionalStringRules(128),
            'font' => $this->optionalStringRules(64),
            'size' => $this->optionalPositiveIntegerRules(),
            'align' => $this->optionalInRules(['left', 'center', 'right']),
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
                'key' => 'text',
                'component' => FilamentFieldType::Text,
                'label' => __('Texte'),
                'helperText' => __('Texte statique affiché lorsque aucune source dynamique n’est définie.'),
            ],
            [
                'key' => 'source',
                'component' => FilamentFieldType::Text,
                'label' => __('Source dynamique'),
                'helperText' => __('Identifiant de source résolu côté Laravel (ex. weather.temperature).'),
            ],
            [
                'key' => 'format',
                'component' => FilamentFieldType::Text,
                'label' => __('Format'),
                'placeholder' => __('{value}°C'),
            ],
            [
                'key' => 'font',
                'component' => FilamentFieldType::Text,
                'label' => __('Police'),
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
                'key' => 'align',
                'component' => FilamentFieldType::Select,
                'label' => __('Alignement'),
                'default' => 'left',
                'options' => [
                    'left' => __('Gauche'),
                    'center' => __('Centre'),
                    'right' => __('Droite'),
                ],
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
