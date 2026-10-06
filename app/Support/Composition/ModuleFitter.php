<?php

namespace App\Support\Composition;

use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PixelBuffer;
use Throwable;

/**
 * Places a module in a rectangle: its content, at its standard size, is centered there. A module is
 * never shrunk (it would stop being readable), so its standard size is also its minimum.
 *
 * A module lays itself out for the whole 64×32 matrix, so it is measured by drawing it.
 */
final class ModuleFitter
{
    /** An image is not measured by what it draws: it fills the rectangle it is given, of any size. */
    private const ImageModule = 'image';

    /** Spare pixels kept on the open sides of a text box so a longer value is not cut. */
    private const Slack = 6;

    public function __construct(
        private ModuleRegistry $registry,
        private PanelPreview $preview,
    ) {}

    /**
     * Size of what the module draws when it is not shrunk.
     *
     * @param  array<string, mixed>  $parameters  Settings of the module; the others keep their default.
     * @return array{w: int, h: int}
     */
    public function naturalSize(string $module, array $parameters = []): array
    {
        $drawn = $this->prepare($module, $parameters);
        $bounds = $drawn === null ? null : $this->bounds($this->draw($module, $drawn['parameters'], $drawn['items']));

        return $bounds === null
            ? ['w' => 8, 'h' => 8]
            : ['w' => $bounds[2] - $bounds[0] + 1, 'h' => $bounds[3] - $bounds[1] + 1];
    }

    /**
     * Smallest size the module can take: its standard size.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{w: int, h: int}
     */
    public function minimumSize(string $module, array $parameters = []): array
    {
        if ($module === self::ImageModule) {
            return ['w' => 1, 'h' => 1];
        }

        return $this->naturalSize($module, $parameters);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint> Elements ready for the canvas, content centered in the rectangle.
     */
    public function fit(string $module, int $x, int $y, int $w, int $h, int $canvasWidth, int $canvasHeight, array $parameters = []): array
    {
        $prepared = $this->prepare($module, $parameters);

        if ($prepared === null) {
            return [];
        }

        if ($module === self::ImageModule) {
            return $this->stretched($prepared['items'], $x, $y, $w, $h);
        }

        $parameters = $prepared['parameters'];
        $bounds = $this->bounds($this->draw($module, $parameters, $prepared['items']));

        if ($bounds === null) {
            return [];
        }

        $items = $this->tighten($module, $parameters, $prepared['items']);
        $drawn = $this->bounds($this->draw($module, $parameters, $items));

        if ($drawn === null) {
            return [];
        }

        $offsetX = $x + intdiv($w - ($drawn[2] - $drawn[0] + 1), 2) - $drawn[0];
        $offsetY = $y + intdiv($h - ($drawn[3] - $drawn[1] + 1), 2) - $drawn[1];

        return $this->blueprints($items, $offsetX, $offsetY, $canvasWidth, $canvasHeight);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<ModuleElementBlueprint>
     */
    private function stretched(array $items, int $x, int $y, int $w, int $h): array
    {
        return array_map(fn (array $item): ModuleElementBlueprint => new ModuleElementBlueprint(
            elementType: $item['element_type'],
            positionX: $x,
            positionY: $y,
            width: $w,
            height: $h,
            color: $item['color'],
            data: $item['data'],
            sortOrder: 0,
        ), $items);
    }

    /**
     * @return array{parameters: array<string, mixed>, items: list<array<string, mixed>>}|null
     */
    private function prepare(string $module, array $parameters = []): ?array
    {
        if (! $this->registry->has($module)) {
            return null;
        }

        $definition = $this->registry->get($module);
        $parameters = array_replace($definition->defaultParameters(), $parameters);
        $items = [];

        try {
            foreach ($definition->elements($parameters) as $blueprint) {
                $items[] = $blueprint->toAttributes();
            }
        } catch (Throwable) {
            return null;
        }

        return ['parameters' => $parameters, 'items' => $items];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @param  list<array<string, mixed>>  $items
     */
    private function draw(string $module, array $parameters, array $items): PixelBuffer
    {
        return $this->preview->renderModuleElements(
            array_map(fn (array $item): ContentElement => new ContentElement($item), $items),
            $module,
            $parameters,
        );
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}|null Lit bounds as left, top, right, bottom.
     */
    private function bounds(PixelBuffer $buffer): ?array
    {
        $lit = $buffer->litPixels();

        if ($lit === []) {
            return null;
        }

        $xs = array_column($lit, 0);
        $ys = array_column($lit, 1);

        return [min($xs), min($ys), max($xs), max($ys)];
    }

    /**
     * Gives each text a box hugging what it draws, so the module can be moved and shrunk without a
     * box left over from the 64-pixel layout getting in the way. Alignment keeps its anchor.
     *
     * @param  array<string, mixed>  $parameters
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function tighten(string $module, array $parameters, array $items): array
    {
        foreach ($items as $index => $item) {
            if ($item['element_type'] !== ContentElementType::Text) {
                continue;
            }

            $bounds = $this->bounds($this->draw($module, $parameters, [$item]));

            if ($bounds === null) {
                continue;
            }

            $left = $item['position_x'];
            $right = $left + $item['width'];
            $align = $item['data']['align'] ?? 'left';

            if ($align === 'center') {
                $center = ($left + $right) / 2;
                $half = max($center - $bounds[0], $bounds[2] + 1 - $center);
                $half = max($half, min($half + self::Slack, $center));
                $left = (int) floor($center - $half);
                $right = (int) ceil($center + $half);
            } elseif ($align === 'right') {
                $left = max(0, $bounds[0] - self::Slack);
            } else {
                $right = $bounds[2] + 1 + self::Slack;
            }

            $items[$index]['position_x'] = max(0, $left);
            $items[$index]['width'] = max(1, $right - max(0, $left));
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<ModuleElementBlueprint>
     */
    private function blueprints(array $items, int $offsetX, int $offsetY, int $canvasWidth, int $canvasHeight): array
    {
        $blueprints = [];

        foreach ($items as $item) {
            $left = max(0, $item['position_x'] + $offsetX);
            $top = max(0, $item['position_y'] + $offsetY);
            $right = min($canvasWidth, $item['position_x'] + $offsetX + $item['width']);
            $bottom = min($canvasHeight, $item['position_y'] + $offsetY + $item['height']);

            if ($right <= $left || $bottom <= $top) {
                continue;
            }

            $blueprints[] = new ModuleElementBlueprint(
                elementType: $item['element_type'],
                positionX: $left,
                positionY: $top,
                width: $right - $left,
                height: $bottom - $top,
                color: $item['color'],
                data: $item['data'],
                sortOrder: 0,
            );
        }

        return $blueprints;
    }
}
