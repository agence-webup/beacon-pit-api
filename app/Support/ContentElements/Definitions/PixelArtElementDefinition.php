<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use Illuminate\Contracts\Validation\ValidationRule;

final class PixelArtElementDefinition extends AbstractContentElementDefinition
{
    /** The most recent drawing pushed by the website. */
    public const SourceLatest = 'latest';

    /** A drawing made in the admin, named by `pixel_art_id`. */
    public const SourceDrawing = 'drawing';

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
            'source' => self::SourceLatest,
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array
    {
        return [
            'source' => $this->optionalInRules([self::SourceLatest, self::SourceDrawing]),
            'pixel_art_id' => ['nullable', 'integer'],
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
                'default' => self::SourceLatest,
                'options' => [
                    self::SourceLatest => 'Dernier dessin reçu',
                    self::SourceDrawing => 'Dessin de l’admin',
                ],
            ],
            [
                'key' => 'pixel_art_id',
                'component' => FilamentFieldType::Number,
                'label' => 'Numéro du dessin de l’admin',
                'default' => null,
            ],
        ];
    }
}
