<?php

namespace App\Support\Composition;

use App\Models\Display;
use App\Support\Preview\Panel;

/**
 * The panel sizes that exist, so a preview can only be asked for a size a display really has.
 */
final class DisplaySizes
{
    /**
     * @return list<array{label: string, width: int, height: int}> One entry per distinct size of the displays; 64 × 32 when there is no display yet.
     */
    public function available(): array
    {
        $sizes = [];

        foreach (Display::query()->orderBy('name')->get() as $display) {
            $sizes["{$display->width}x{$display->height}"][] = $display;
        }

        if ($sizes === []) {
            return [['label' => Panel::Width.' × '.Panel::Height, 'width' => Panel::Width, 'height' => Panel::Height]];
        }

        $available = [];

        foreach ($sizes as $displays) {
            $names = implode(', ', array_map(fn (Display $display): string => $display->name, $displays));
            $available[] = [
                'label' => "{$displays[0]->width} × {$displays[0]->height} ({$names})",
                'width' => $displays[0]->width,
                'height' => $displays[0]->height,
            ];
        }

        usort($available, fn (array $a, array $b): int => [$a['width'], $a['height']] <=> [$b['width'], $b['height']]);

        return $available;
    }
}
