<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class EventModuleDefinition implements ModuleDefinition
{
    /** A text smaller than {@see Panel::LineBox} is drawn condensed, four pixels a letter. */
    private const CondensedSize = 7;

    private const CondensedAdvance = 4;

    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return ContentType::Event;
    }

    public function label(): string
    {
        return __('Calendrier d’événements');
    }

    public function description(): string
    {
        return __('Affiche les prochains événements d’une source, sans calendrier externe pour l’instant.');
    }

    public function contentType(): string
    {
        return ContentType::Event;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'source' => 'calendar',
            'count' => 2,
            'format' => 'time_title',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'source' => ['required', 'string', Rule::in(['calendar', 'manual'])],
            'count' => ['required', 'integer', 'min:1', 'max:3'],
            'format' => ['required', 'string', Rule::in(['title', 'time_title'])],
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
                'key' => 'source',
                'component' => FilamentFieldType::Select,
                'label' => __('Source'),
                'required' => true,
                'default' => 'calendar',
                'options' => [
                    'calendar' => __('Calendrier'),
                    'manual' => __('Saisie manuelle'),
                ],
                'helperText' => __('Identifiant de la future source. L’aperçu utilise des événements d’exemple.'),
            ],
            [
                'key' => 'count',
                'component' => FilamentFieldType::Number,
                'label' => __('Nombre d’événements'),
                'required' => true,
                'default' => 2,
                'min' => 1,
                'max' => 3,
            ],
            [
                'key' => 'format',
                'component' => FilamentFieldType::Select,
                'label' => __('Format'),
                'required' => true,
                'default' => 'time_title',
                'options' => [
                    'title' => __('Titre'),
                    'time_title' => __('Heure et titre'),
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
        $count = max(1, min(3, (int) ($parameters['count'] ?? 2)));
        $format = is_string($parameters['format'] ?? null) ? $parameters['format'] : 'time_title';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';

        if ($format === 'time_title') {
            return $this->pairedEvents($count, $color);
        }

        $lines = [];

        for ($index = 1; $index <= $count; $index++) {
            $lines[] = [
                'source' => "event.{$index}.title",
                'format' => '{value}',
                'text' => '',
            ];
        }

        return $this->layout->place($lines, $color, align: 'left');
    }

    /**
     * Two events stack the hour above the title. Three events share one row each,
     * because six full-size lines do not fit on the panel: the condensed font (4 px a letter)
     * leaves ten letters to the title next to the five of the hour.
     *
     * @return list<ModuleElementBlueprint>
     */
    private function pairedEvents(int $count, string $color): array
    {
        if ($count <= 2) {
            $lines = [];

            for ($index = 1; $index <= $count; $index++) {
                $lines[] = [
                    'source' => "event.{$index}.time",
                    'format' => '{value}',
                    'text' => '',
                ];
                $lines[] = [
                    'source' => "event.{$index}.title",
                    'format' => '{value}',
                    'text' => '',
                ];
            }

            return $this->layout->place($lines, $color, align: 'left');
        }

        $rowHeight = Panel::LineBox;
        $gap = Panel::LineGap;
        $total = ($rowHeight * $count) + ($gap * ($count - 1));
        $y = max(0, intdiv(Panel::Height - $total, 2));
        $timeWidth = 5 * self::CondensedAdvance;
        $titleX = $timeWidth + $gap;
        $titleWidth = Panel::Width - $titleX;
        $elements = [];
        $sortOrder = 0;

        for ($index = 1; $index <= $count; $index++) {
            $elements[] = $this->eventText("event.{$index}.time", 0, $y, $timeWidth, $sortOrder, $color);
            $sortOrder++;
            $elements[] = $this->eventText("event.{$index}.title", $titleX, $y, $titleWidth, $sortOrder, $color);
            $sortOrder++;
            $y += $rowHeight + $gap;
        }

        return $elements;
    }

    private function eventText(string $source, int $x, int $y, int $width, int $sortOrder, string $color): ModuleElementBlueprint
    {
        return new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: $x,
            positionY: $y,
            width: $width,
            height: Panel::LineBox,
            color: $color,
            data: [
                'text' => '',
                'source' => $source,
                'format' => '{value}',
                'size' => self::CondensedSize,
                'align' => 'left',
                'color' => $color,
            ],
            sortOrder: $sortOrder,
        );
    }
}
