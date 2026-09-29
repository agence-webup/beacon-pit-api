<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelWrappedText;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class AlertModuleDefinition implements ModuleDefinition
{
    public function key(): string
    {
        return ContentType::Alert;
    }

    public function label(): string
    {
        return 'Alerte';
    }

    public function description(): string
    {
        return 'Affiche un message en rouge. La taille et les retours à la ligne s’adaptent au texte.';
    }

    public function contentType(): string
    {
        return ContentType::Alert;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'message' => 'ALERTE',
            'level' => 'critical',
            'behavior' => 'static',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'message' => ['required', 'string', 'max:40'],
            'level' => ['required', 'string', Rule::in(['info', 'warning', 'critical'])],
            'behavior' => ['required', 'string', Rule::in(['static', 'blink'])],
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
                'component' => FilamentFieldType::Textarea,
                'label' => 'Message',
                'required' => true,
                'default' => 'ALERTE',
                'rows' => 4,
                'columnSpan' => 'full',
                'helperText' => 'Jusqu’à 40 caractères. Le texte revient à la ligne, et la taille diminue s’il est long.',
            ],
            [
                'key' => 'level',
                'component' => FilamentFieldType::Select,
                'label' => 'Niveau',
                'required' => true,
                'default' => 'critical',
                'options' => [
                    'info' => 'Information',
                    'warning' => 'Avertissement',
                    'critical' => 'Critique',
                ],
                'helperText' => 'Le niveau est enregistré pour le renderer. L’aperçu reste rouge.',
            ],
            [
                'key' => 'behavior',
                'component' => FilamentFieldType::Select,
                'label' => 'Comportement',
                'required' => true,
                'default' => 'static',
                'options' => [
                    'static' => 'Fixe',
                    'blink' => 'Clignotement',
                ],
                'helperText' => 'Le clignotement sera appliqué par le renderer. L’aperçu montre une image fixe.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $message = is_string($parameters['message'] ?? null) ? $parameters['message'] : 'ALERTE';
        $color = '#FF0000';
        $wrapped = new PanelWrappedText;
        $lines = $wrapped->lines($message, 'ALERTE');
        $scale = $wrapped->scale($lines);
        $lineHeight = Panel::LineBox * $scale;
        $total = $lineHeight * count($lines);
        $bar = $total + 2 <= Panel::Height;
        $available = $bar ? Panel::Height - 2 : Panel::Height;
        $y = ($bar ? 2 : 0) + max(0, intdiv($available - $total, 2));
        $elements = [];

        if ($bar) {
            $elements[] = new ModuleElementBlueprint(
                elementType: ContentElementType::Rectangle,
                positionX: 0,
                positionY: 0,
                width: Panel::Width,
                height: 2,
                color: $color,
                data: [
                    'color' => $color,
                    'filled' => true,
                    'thickness' => 1,
                ],
                sortOrder: 0,
            );
        }

        foreach ($lines as $index => $line) {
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
