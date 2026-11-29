<?php

namespace App\Support\Modules\Definitions;

use App\Models\Composition;
use App\Support\Composition\CompositionRenderer;
use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Shows a composition drawn in the composition editor.
 */
final class CompositionModuleDefinition implements ModuleDefinition
{
    public const Key = 'composition';

    public function key(): string
    {
        return self::Key;
    }

    public function label(): string
    {
        return __('Composition');
    }

    public function description(): string
    {
        return __('Affiche une composition personnalisée créée dans l’éditeur de composition.');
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
            'composition_id' => null,
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'composition_id' => ['required', 'integer', 'exists:compositions,id'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'composition_id',
                'component' => FilamentFieldType::Composition,
                'label' => __('Composition'),
                'required' => true,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $id = $parameters['composition_id'] ?? null;
        $composition = is_numeric($id) ? Composition::find((int) $id) : null;

        if ($composition === null) {
            return [];
        }

        return app(CompositionRenderer::class)->elements($composition->widgets, Panel::Width, Panel::Height);
    }
}
