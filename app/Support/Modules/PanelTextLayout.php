<?php

namespace App\Support\Modules;

use App\Support\ContentElementType;
use App\Support\Preview\Panel;

/**
 * Places text and icon elements on the 64×32 matrix without exposing coordinates
 * to the person configuring a module.
 */
final class PanelTextLayout
{
    /**
     * @param  list<array{
     *     source?: string|null,
     *     format?: string|null,
     *     text?: string,
     *     size?: int,
     * }>  $lines
     * @return list<ModuleElementBlueprint>
     */
    public function place(
        array $lines,
        string $color,
        string $anchor = 'middle',
        string $align = 'left',
        int $x = 1,
        int $width = Panel::Width - 2,
        int $sortOffset = 0,
    ): array {
        if ($lines === []) {
            return [];
        }

        $heights = [];

        foreach ($lines as $line) {
            $size = $line['size'] ?? Panel::LineBox;
            $heights[] = max(Panel::LineBox, $size);
        }

        $gap = count($lines) > 3 ? 0 : Panel::LineGap;
        $total = array_sum($heights) + ($gap * (count($lines) - 1));

        if ($total > Panel::Height) {
            $gap = 0;
            $total = array_sum($heights);
        }

        $y = match ($anchor) {
            'top' => 1,
            'bottom' => max(0, Panel::Height - $total - 1),
            default => max(0, intdiv(Panel::Height - $total, 2)),
        };

        $elements = [];

        foreach ($lines as $index => $line) {
            $height = $heights[$index];
            $elements[] = new ModuleElementBlueprint(
                elementType: ContentElementType::Text,
                positionX: $x,
                positionY: $y,
                width: $width,
                height: $height,
                color: $color,
                data: [
                    'text' => $line['text'] ?? '',
                    'source' => $line['source'] ?? null,
                    'format' => $line['format'] ?? null,
                    'size' => $line['size'] ?? Panel::LineBox,
                    'align' => $align,
                    'color' => $color,
                ],
                sortOrder: $sortOffset + $index,
            );
            $y += $height + $gap;
        }

        return $elements;
    }

    public function icon(string $name, int $x, int $y, string $color, int $sortOrder, int $size = 8): ModuleElementBlueprint
    {
        return new ModuleElementBlueprint(
            elementType: ContentElementType::Icon,
            positionX: $x,
            positionY: $y,
            width: $size,
            height: $size,
            color: $color,
            data: [
                'icon' => $name,
                'size' => $size,
                'color' => $color,
            ],
            sortOrder: $sortOrder,
        );
    }
}
