<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\HasTranslatableParameters;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelWrappedText;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class TextModuleDefinition implements HasTranslatableParameters, ModuleDefinition
{
    /**
     * @return list<string>
     */
    public function translatableParameters(): array
    {
        return ['message'];
    }

    public function key(): string
    {
        return 'text';
    }

    public function label(): string
    {
        return __('Texte');
    }

    public function description(): string
    {
        return __('Affiche un texte. La taille et les retours à la ligne s’adaptent au message.');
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
            'message' => 'BONJOUR',
            'layout' => 'center',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'message' => ['required', 'string', 'max:40'],
            'layout' => ['required', 'string', Rule::in(['center', 'top', 'bottom'])],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'message',
                'drawn' => true,
                'translatable' => true,
                'component' => FilamentFieldType::Textarea,
                'label' => __('Texte'),
                'required' => true,
                'default' => 'BONJOUR',
                'rows' => 4,
                'columnSpan' => 'full',
                'helperText' => __('Jusqu’à 40 caractères. Le texte revient à la ligne, et la taille diminue s’il est long.'),
            ],
            [
                'key' => 'layout',
                'component' => FilamentFieldType::Select,
                'label' => __('Disposition'),
                'required' => true,
                'default' => 'center',
                'options' => [
                    'center' => __('Centré'),
                    'top' => __('Haut'),
                    'bottom' => __('Bas'),
                ],
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur'),
                'required' => true,
                'default' => '#FFFFFF',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $message = is_string($parameters['message'] ?? null) ? $parameters['message'] : 'BONJOUR';
        $layout = is_string($parameters['layout'] ?? null) ? $parameters['layout'] : 'center';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $anchor = match ($layout) {
            'top' => 'top',
            'bottom' => 'bottom',
            default => 'middle',
        };
        $wrapped = new PanelWrappedText;
        $lines = $wrapped->lines($message, 'BONJOUR');
        $lineHeight = Panel::LineBox * $wrapped->scale($lines);
        $total = $lineHeight * count($lines);
        $y = match ($anchor) {
            'top' => 1,
            'bottom' => Panel::Height - $total - 1,
            default => intdiv(Panel::Height - $total, 2),
        };
        $y = max(0, min($y, Panel::Height - $total));
        $elements = [];

        foreach ($lines as $line) {
            $elements[] = new ModuleElementBlueprint(
                elementType: ContentElementType::Text,
                positionX: 0,
                positionY: $y,
                width: Panel::Width,
                height: $lineHeight,
                color: $color,
                data: [
                    'text' => $line,
                    'source' => null,
                    'format' => null,
                    'size' => $lineHeight,
                    'align' => 'center',
                    'color' => $color,
                ],
                sortOrder: count($elements),
            );
            $y += $lineHeight;
        }

        return $elements;
    }
}
