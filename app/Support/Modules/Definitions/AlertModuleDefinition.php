<?php

namespace App\Support\Modules\Definitions;

use App\Support\AlertLevel;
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
        return __('Alerte');
    }

    public function description(): string
    {
        return __('Affiche un message d’alerte dont la couleur suit le niveau (bleu, orange, rouge), fixe ou clignotant. La taille et les retours à la ligne s’adaptent au texte.');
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
                'drawn' => true,
                'component' => FilamentFieldType::Textarea,
                'label' => __('Message'),
                'required' => true,
                'default' => 'ALERTE',
                'rows' => 4,
                'columnSpan' => 'full',
                'helperText' => __('Jusqu’à 40 caractères. Le texte revient à la ligne, et la taille diminue s’il est long.'),
            ],
            [
                'key' => 'level',
                'component' => FilamentFieldType::Select,
                'label' => __('Niveau'),
                'required' => true,
                'default' => 'critical',
                'options' => [
                    'info' => __('Information'),
                    'warning' => __('Avertissement'),
                    'critical' => __('Critique'),
                ],
                'helperText' => __('Donne la couleur du message : bleu (information), orange (avertissement) ou rouge (critique).'),
            ],
            [
                'key' => 'behavior',
                'component' => FilamentFieldType::Select,
                'label' => __('Comportement'),
                'required' => true,
                'default' => 'static',
                'options' => [
                    'static' => __('Fixe'),
                    'blink' => __('Clignotement'),
                ],
                'helperText' => __('Clignotement : le panneau alterne le message et un écran noir (environ une seconde). L’aperçu montre l’image fixe ; le clignotement se voit sur le panneau.'),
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
        $color = AlertLevel::panelColor(is_string($parameters['level'] ?? null) ? $parameters['level'] : null);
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
