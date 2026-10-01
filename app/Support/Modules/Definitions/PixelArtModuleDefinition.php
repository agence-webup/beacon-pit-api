<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;

final class PixelArtModuleDefinition implements ModuleDefinition
{
    public function key(): string
    {
        return 'pixel-art';
    }

    public function label(): string
    {
        return 'Pixel art';
    }

    public function description(): string
    {
        return 'Affiche le dernier dessin envoyé par le site de pixel art. Il se met à jour dès qu’un nouveau dessin arrive.';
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
        return [];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        return [
            new ModuleElementBlueprint(
                elementType: ContentElementType::PixelArt,
                positionX: 0,
                positionY: 0,
                width: Panel::Width,
                height: Panel::Height,
                data: ['source' => 'latest'],
                sortOrder: 0,
            ),
        ];
    }
}
