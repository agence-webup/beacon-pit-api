<?php

namespace App\Support\Modules\Definitions;

use App\Models\PixelArt;
use App\Rules\PixelArtChoice;
use App\Support\ContentElements\Definitions\PixelArtElementDefinition;
use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;

final class PixelArtModuleDefinition implements ModuleDefinition
{
    public const Latest = 'latest';

    public function key(): string
    {
        return 'pixel-art';
    }

    public function label(): string
    {
        return __('Pixel art');
    }

    public function description(): string
    {
        return __('Affiche le dernier dessin envoyé par le site de pixel art, qui se met à jour dès qu’un nouveau dessin arrive, ou un dessin réalisé dans l’admin.');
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
            'source' => self::Latest,
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'source' => ['nullable', new PixelArtChoice],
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
                'component' => FilamentFieldType::PixelArt,
                'label' => __('Dessin'),
                'default' => self::Latest,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $source = $parameters['source'] ?? self::Latest;
        $data = ['source' => PixelArtElementDefinition::SourceLatest];

        if (is_numeric($source)) {
            if (! PixelArt::query()->whereKey((int) $source)->exists()) {
                return [];
            }

            $data = ['source' => PixelArtElementDefinition::SourceDrawing, 'pixel_art_id' => (int) $source];
        }

        return [
            new ModuleElementBlueprint(
                elementType: ContentElementType::PixelArt,
                positionX: 0,
                positionY: 0,
                width: Panel::Width,
                height: Panel::Height,
                data: $data,
                sortOrder: 0,
            ),
        ];
    }
}
