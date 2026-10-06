<?php

namespace App\Support\Composition;

use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\BitmapFont;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PixelBuffer;
use Illuminate\Support\Facades\Validator;

/**
 * Turns a composition into the elements the panel draws, for a display of any size.
 *
 * Widgets are positioned relatively (0–1) and drawn in list order, the last one on top. Rendering goes
 * through the same elements a stored content uses, so the editor shows what the panel will show.
 * Texts shrink to fit their rectangle without going under the normal font; modules keep their standard
 * size and are centered in theirs by {@see ModuleFitter}. Neither goes under that size: a smaller
 * rectangle grows around its center.
 */
final class CompositionRenderer
{
    public const Kinds = ['text', 'rectangle', 'module'];

    public const TextSizes = [8, 16, 24];

    public const Aligns = ['left', 'center', 'right'];

    public function __construct(
        private PanelPreview $preview,
        private ModuleRegistry $registry,
        private ModuleFitter $fitter,
        private BitmapFont $font,
    ) {}

    /**
     * @param  array<mixed>  $widgets
     */
    public function render(array $widgets, int $width, int $height): PixelBuffer
    {
        $width = max(1, min(256, $width));
        $height = max(1, min(256, $height));
        $elements = array_map(
            fn (ModuleElementBlueprint $blueprint): ContentElement => new ContentElement($blueprint->toAttributes()),
            $this->elements($widgets, $width, $height),
        );

        return $this->preview->render($elements, null, $width, $height);
    }

    /**
     * @param  array<mixed>  $widgets
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $widgets, int $width, int $height): array
    {
        $blueprints = [];

        foreach ($this->normalize($widgets) as $widget) {
            $x = min($width - 1, (int) round($widget['x'] * $width));
            $y = min($height - 1, (int) round($widget['y'] * $height));
            $w = max(1, min($width - $x, (int) round($widget['w'] * $width)));
            $h = max(1, min($height - $y, (int) round($widget['h'] * $height)));

            if ($widget['kind'] === 'module') {
                $minimum = $this->moduleSize((string) $widget['module'], $widget['params']);
                [$x, $y, $w, $h] = $this->atLeast($minimum['minW'], $minimum['minH'], $x, $y, $w, $h, $width, $height);
            } elseif ($widget['kind'] === 'text') {
                [$x, $y, $w, $h] = $this->atLeast($this->textWidth($widget['text']), BitmapFont::Height + 1, $x, $y, $w, $h, $width, $height);
            }

            $produced = $widget['kind'] === 'module'
                ? $this->fitter->fit((string) $widget['module'], $x, $y, $w, $h, $width, $height, $widget['params'])
                : [$this->shape($widget, $x, $y, $w, $h)];

            foreach ($produced as $blueprint) {
                $blueprints[] = $this->withSortOrder($blueprint, count($blueprints));
            }
        }

        return $blueprints;
    }

    /**
     * Pixel size that exactly frames what a module draws. It is also the smallest it can take.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{w: int, h: int, minW: int, minH: int}
     */
    public function moduleSize(string $module, array $parameters = []): array
    {
        $parameters = $this->moduleParameters($module, $parameters);
        $natural = $this->fitter->naturalSize($module, $parameters);
        $minimum = $this->fitter->minimumSize($module, $parameters);

        return [
            'w' => $natural['w'],
            'h' => $natural['h'],
            'minW' => min($natural['w'], $minimum['w']),
            'minH' => min($natural['h'], $minimum['h']),
        ];
    }

    /**
     * A rectangle smaller than the minimum of its widget grows around its center.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function atLeast(int $minW, int $minH, int $x, int $y, int $w, int $h, int $width, int $height): array
    {
        $newW = min($width, max($w, $minW));
        $newH = min($height, max($h, $minH));

        return [
            max(0, min($width - $newW, $x - intdiv($newW - $w, 2))),
            max(0, min($height - $newH, $y - intdiv($newH - $h, 2))),
            $newW,
            $newH,
        ];
    }

    /**
     * Width of a text in the normal font, the smallest it is shown in.
     */
    private function textWidth(string $text): int
    {
        return max(1, mb_strlen($this->font->normalize($text)) * BitmapFont::Advance);
    }

    /**
     * The settings of a module widget: the module's defaults, overridden by the valid values received.
     * An invalid value falls back to its default, an unknown setting is dropped.
     *
     * @return array<string, mixed>
     */
    public function moduleParameters(string $module, mixed $received): array
    {
        if (! $this->registry->has($module)) {
            return [];
        }

        $definition = $this->registry->get($module);
        $rules = $definition->parameterValidationRules();
        $defaults = $definition->defaultParameters();
        $received = is_array($received) ? array_intersect_key($received, $defaults) : [];
        $parameters = $defaults;

        foreach ($received as $key => $value) {
            if (! Validator::make([$key => $value], [$key => $rules[$key] ?? []])->fails()) {
                $parameters[$key] = $value;
            }
        }

        return $parameters;
    }

    /**
     * Drops anything unknown and clamps the rest, so the stored layout is always renderable.
     *
     * @param  array<mixed>  $widgets
     * @return list<array{id: string, kind: string, module: string|null, params: array<string, mixed>, text: string, color: string, size: int, align: string, x: float, y: float, w: float, h: float}>
     */
    public function normalize(array $widgets): array
    {
        $clean = [];

        foreach (array_slice($widgets, 0, 50) as $widget) {
            if (! is_array($widget) || ! in_array($widget['kind'] ?? null, self::Kinds, true)) {
                continue;
            }

            $module = is_string($widget['module'] ?? null) ? $widget['module'] : null;

            if ($widget['kind'] === 'module' && ($module === null || $module === CompositionModuleDefinition::Key || ! $this->registry->has($module))) {
                continue;
            }

            $x = min(0.99, $this->unit($widget['x'] ?? 0));
            $y = min(0.99, $this->unit($widget['y'] ?? 0));
            $size = (int) ($widget['size'] ?? 8);

            $clean[] = [
                'id' => is_string($widget['id'] ?? null) ? substr($widget['id'], 0, 40) : uniqid('w'),
                'kind' => $widget['kind'],
                'module' => $module,
                'params' => $widget['kind'] === 'module' ? $this->moduleParameters((string) $module, $widget['params'] ?? []) : [],
                'text' => is_string($widget['text'] ?? null) ? mb_substr($widget['text'], 0, 60) : '',
                'color' => is_string($widget['color'] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/', $widget['color']) === 1 ? $widget['color'] : '#FFFFFF',
                'size' => in_array($size, self::TextSizes, true) ? $size : 8,
                'align' => in_array($widget['align'] ?? null, self::Aligns, true) ? $widget['align'] : 'center',
                'x' => $x,
                'y' => $y,
                'w' => max(0.01, min(1 - $x, $this->unit($widget['w'] ?? 0.25))),
                'h' => max(0.01, min(1 - $y, $this->unit($widget['h'] ?? 0.25))),
            ];
        }

        return $clean;
    }

    /**
     * @param  array{kind: string, text: string, color: string, size: int, align: string}  $widget
     */
    private function shape(array $widget, int $x, int $y, int $w, int $h): ModuleElementBlueprint
    {
        if ($widget['kind'] === 'rectangle') {
            return new ModuleElementBlueprint(ContentElementType::Rectangle, $x, $y, $w, $h, $widget['color']);
        }

        return new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: $x,
            positionY: $y,
            width: $w,
            height: $h,
            color: $widget['color'],
            data: [
                'text' => $widget['text'],
                'source' => null,
                'format' => null,
                'size' => $this->textSize($widget['text'], $widget['size'], $w, $h),
                'align' => $widget['align'],
                'color' => $widget['color'],
            ],
        );
    }

    /**
     * Largest font up to the wanted size whose text fits the rectangle, never under the normal font.
     */
    private function textSize(string $text, int $wanted, int $w, int $h): int
    {
        $length = mb_strlen($this->font->normalize($text));
        $best = 8;

        foreach (self::TextSizes as $size) { // ascending: the last one that fits wins
            $scale = intdiv($size, 8);

            if ($size <= $wanted && $length * BitmapFont::Advance * $scale <= $w && BitmapFont::Height * $scale <= $h) {
                $best = $size;
            }
        }

        return $best;
    }

    private function withSortOrder(ModuleElementBlueprint $blueprint, int $sortOrder): ModuleElementBlueprint
    {
        return new ModuleElementBlueprint(
            $blueprint->elementType,
            $blueprint->positionX,
            $blueprint->positionY,
            $blueprint->width,
            $blueprint->height,
            $blueprint->color,
            $blueprint->data,
            $sortOrder,
        );
    }

    private function unit(mixed $value): float
    {
        return is_numeric($value) ? max(0.0, min(1.0, (float) $value)) : 0.0;
    }
}
