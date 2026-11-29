<?php

namespace App\Support\Preview;

use App\Models\Composition;
use App\Models\Content;
use App\Models\ContentElement;
use App\Models\PixelArt;
use App\Services\Weather\OpenWeatherCityQuery;
use App\Support\ContentElements\Definitions\PixelArtElementDefinition;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Locale;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\ModuleSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Rasterizes a content scene onto the 64×32 matrix.
 *
 * The input is the same list of {@see ContentElement} the future renderer will receive.
 */
final class PanelPreview
{
    public function __construct(
        private PreviewValueResolver $values,
        private PreviewWeatherContext $weatherContext,
        private BitmapFont $font,
        private BitmapIcon $icons,
        private ImageRasterizer $images,
        private ModuleRegistry $modules,
    ) {}

    /**
     * @param  iterable<ContentElement>  $elements
     */
    public function render(iterable $elements, ?CarbonInterface $at = null, ?int $width = null, ?int $height = null): PixelBuffer
    {
        $buffer = new PixelBuffer($width ?? Panel::Width, $height ?? Panel::Height);
        $moment = $at ?? Carbon::now();

        foreach ($elements as $element) {
            $this->paint($buffer, $element, $moment);
        }

        return $buffer;
    }

    public function renderContent(Content $content, ?CarbonInterface $at = null): PixelBuffer
    {
        $content->load('elements');
        $settings = $content->moduleSettings();

        return $this->renderModuleElements(
            $this->elementsInCurrentLocale($content, $settings),
            $settings?->module,
            $settings->parameters ?? [],
            $at,
        );
    }

    /**
     * The elements stored on a content are those of the default language. In another one, a module is drawn again
     * from its parameters, so that its own texts and the ones the module adds (units, labels) follow the language.
     *
     * @return iterable<ContentElement>
     */
    private function elementsInCurrentLocale(Content $content, ?ModuleSettings $settings): iterable
    {
        $locale = app()->getLocale();

        if ($settings === null || $locale === Locale::default() || ! $this->modules->has($settings->module)) {
            return $content->elements;
        }

        $parameters = $this->modules->parametersForLocale(
            $settings->module,
            array_replace($this->modules->defaultParametersFor($settings->module), $settings->parameters),
            $locale,
        );

        return array_map(
            fn (ModuleElementBlueprint $blueprint): ContentElement => new ContentElement($blueprint->toAttributes()),
            $this->modules->get($settings->module)->elements($parameters),
        );
    }

    /**
     * Render elements produced by a module, using the module's city for weather sources.
     *
     * @param  iterable<ContentElement>  $elements
     * @param  array<string, mixed>  $parameters
     */
    public function renderModuleElements(iterable $elements, ?string $module, array $parameters, ?CarbonInterface $at = null): PixelBuffer
    {
        $this->applyWeatherContext($module, $parameters);

        try {
            return $this->render($elements, $at);
        } finally {
            $this->weatherContext->clear();
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function applyWeatherContext(?string $module, array $parameters): void
    {
        if ($module === CompositionModuleDefinition::Key) {
            $parameters = $this->weatherParametersOfComposition($parameters);
            $module = $parameters === [] ? $module : ContentType::Weather;
        }

        $city = $parameters['city'] ?? null;

        if (! in_array($module, [ContentType::Weather, 'clock-weather'], true)
            || ! is_string($city)
            || trim($city) === '') {
            $this->weatherContext->clear();

            return;
        }

        $this->weatherContext->use(OpenWeatherCityQuery::fromModuleLabel($city));
    }

    /**
     * A composition shows the weather of the first weather module it holds.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function weatherParametersOfComposition(array $parameters): array
    {
        $id = $parameters['composition_id'] ?? null;
        $composition = is_numeric($id) ? Composition::find((int) $id) : null;

        foreach ($composition->widgets ?? [] as $widget) {
            if (in_array($widget['module'] ?? null, [ContentType::Weather, 'clock-weather'], true) && is_array($widget['params'] ?? null)) {
                return $widget['params'];
            }
        }

        return [];
    }

    private function paint(PixelBuffer $buffer, ContentElement $element, CarbonInterface $at): void
    {
        if ($element->element_type === ContentElementType::Text) {
            $this->paintText($buffer, $element, $at);

            return;
        }

        if ($element->element_type === ContentElementType::Rectangle) {
            $this->paintRectangle($buffer, $element);

            return;
        }

        if ($element->element_type === ContentElementType::Pixel) {
            $buffer->set($element->position_x, $element->position_y, $this->color($element));

            return;
        }

        if ($element->element_type === ContentElementType::Icon) {
            $this->paintIcon($buffer, $element);

            return;
        }

        if ($element->element_type === ContentElementType::Image) {
            $this->paintImage($buffer, $element);

            return;
        }

        if ($element->element_type === ContentElementType::PixelArt) {
            $this->paintPixelArt($buffer, $element);
        }
    }

    private function paintPixelArt(PixelBuffer $buffer, ContentElement $element): void
    {
        $drawingId = ($element->data['source'] ?? null) === PixelArtElementDefinition::SourceDrawing
            ? (int) ($element->data['pixel_art_id'] ?? 0)
            : null;
        $pixelArt = $drawingId === null ? PixelArt::latest() : PixelArt::find($drawingId);

        foreach ($pixelArt?->pixels ?? [] as [$x, $y, $color]) {
            $x += $element->position_x;
            $y += $element->position_y;

            if ($this->contains($element, $x, $y)) {
                $buffer->set($x, $y, $color);
            }
        }
    }

    private function paintRectangle(PixelBuffer $buffer, ContentElement $element): void
    {
        $color = $this->color($element);

        for ($offsetY = 0; $offsetY < $element->height; $offsetY++) {
            for ($offsetX = 0; $offsetX < $element->width; $offsetX++) {
                $buffer->set($element->position_x + $offsetX, $element->position_y + $offsetY, $color);
            }
        }
    }

    private function paintText(PixelBuffer $buffer, ContentElement $element, CarbonInterface $at): void
    {
        $text = $this->font->normalize($this->values->resolve($element, $at));

        if ($text === '') {
            return;
        }

        $condensed = $this->isCondensed($element);
        $scale = $condensed ? 1 : $this->scale($element);
        $advance = $condensed ? 4 : BitmapFont::Advance * $scale;
        $color = $this->color($element);
        $textWidth = Str::length($text) * $advance;
        $glyphHeight = BitmapFont::Height * $scale;
        $cursorX = $this->alignedX($element, $textWidth);
        $cursorY = $element->position_y + intdiv(max(0, $element->height - $glyphHeight), 2);

        $length = Str::length($text);

        for ($index = 0; $index < $length; $index++) {
            $rows = $this->font->rows(Str::substr($text, $index, 1));

            if ($condensed) {
                $rows = array_map(
                    fn (string $row): string => substr($row, 0, $advance),
                    $rows,
                );
            }

            $this->drawGlyph($buffer, $element, $rows, $cursorX, $cursorY, $scale, $color);
            $cursorX += $advance;
        }
    }

    /**
     * @param  list<string>  $rows
     */
    private function drawGlyph(
        PixelBuffer $buffer,
        ContentElement $element,
        array $rows,
        int $originX,
        int $originY,
        int $scale,
        string $color,
    ): void {
        foreach ($rows as $rowIndex => $row) {
            $columns = strlen($row);

            for ($column = 0; $column < $columns; $column++) {
                if ($row[$column] !== '1') {
                    continue;
                }

                for ($offsetY = 0; $offsetY < $scale; $offsetY++) {
                    for ($offsetX = 0; $offsetX < $scale; $offsetX++) {
                        $x = $originX + ($column * $scale) + $offsetX;
                        $y = $originY + ($rowIndex * $scale) + $offsetY;

                        if (! $this->contains($element, $x, $y)) {
                            continue;
                        }

                        $buffer->set($x, $y, $color);
                    }
                }
            }
        }
    }

    private function alignedX(ContentElement $element, int $textWidth): int
    {
        $align = is_array($element->data) ? ($element->data['align'] ?? 'left') : 'left';

        return match ($align) {
            'center' => $element->position_x + intdiv($element->width - $textWidth, 2),
            'right' => $element->position_x + $element->width - $textWidth,
            default => $element->position_x,
        };
    }

    private function scale(ContentElement $element): int
    {
        return max(1, intdiv($this->fontSize($element), Panel::LineBox));
    }

    private function isCondensed(ContentElement $element): bool
    {
        $size = $this->fontSize($element);

        return $size > 0 && $size < Panel::LineBox;
    }

    private function fontSize(ContentElement $element): int
    {
        $size = is_array($element->data) ? ($element->data['size'] ?? Panel::LineBox) : Panel::LineBox;

        return is_numeric($size) ? (int) $size : Panel::LineBox;
    }

    private function color(ContentElement $element): string
    {
        $dataColor = is_array($element->data) ? ($element->data['color'] ?? null) : null;

        if (is_string($dataColor) && $dataColor !== '') {
            return $dataColor;
        }

        if (is_string($element->color) && $element->color !== '') {
            return $element->color;
        }

        return '#FFFFFF';
    }

    private function paintIcon(PixelBuffer $buffer, ContentElement $element): void
    {
        $name = is_array($element->data) ? ($element->data['icon'] ?? null) : null;

        if (! is_string($name) || ! $this->icons->has($name)) {
            return;
        }

        $this->paintBitmap($buffer, $element, $this->icons->rows($name), $this->color($element));
    }

    private function paintImage(PixelBuffer $buffer, ContentElement $element): void
    {
        if ($this->paintStorageImage($buffer, $element)) {
            return;
        }

        $color = $this->color($element);

        for ($offsetX = 0; $offsetX < $element->width; $offsetX++) {
            $buffer->set($element->position_x + $offsetX, $element->position_y, $color);
            $buffer->set($element->position_x + $offsetX, $element->position_y + $element->height - 1, $color);
        }

        for ($offsetY = 0; $offsetY < $element->height; $offsetY++) {
            $buffer->set($element->position_x, $element->position_y + $offsetY, $color);
            $buffer->set($element->position_x + $element->width - 1, $element->position_y + $offsetY, $color);
        }

        if ($this->icons->has('image')) {
            $this->paintBitmap($buffer, $element, $this->icons->rows('image'), $color);
        }
    }

    /**
     * The converted picture of an element that points to a file of the storage.
     *
     * @return bool False when there is no readable picture: the caller draws the frame instead.
     */
    private function paintStorageImage(PixelBuffer $buffer, ContentElement $element): bool
    {
        $data = is_array($element->data) ? $element->data : [];
        $path = $data['path'] ?? null;

        if (($data['source'] ?? null) !== 'storage' || ! is_string($path) || $path === '') {
            return false;
        }

        $pixels = $this->images->pixels($path, $element->width, $element->height, is_string($data['fit'] ?? null) ? $data['fit'] : 'contain', is_numeric($data['rotation'] ?? null) ? (int) $data['rotation'] : 0);

        if ($pixels === null) {
            return false;
        }

        $opacity = is_numeric($data['opacity'] ?? null) ? max(0.0, min(1.0, (float) $data['opacity'])) : 1.0;

        foreach ($pixels as [$x, $y, $color]) {
            $buffer->set($element->position_x + $x, $element->position_y + $y, $opacity === 1.0 ? $color : $this->dim($color, $opacity));
        }

        return true;
    }

    private function dim(string $color, float $factor): string
    {
        return sprintf(
            '#%02X%02X%02X',
            (int) round(hexdec(substr($color, 1, 2)) * $factor),
            (int) round(hexdec(substr($color, 3, 2)) * $factor),
            (int) round(hexdec(substr($color, 5, 2)) * $factor),
        );
    }

    /**
     * @param  list<string>  $rows
     */
    private function paintBitmap(PixelBuffer $buffer, ContentElement $element, array $rows, string $color): void
    {
        $glyphHeight = count($rows);
        $glyphWidth = $glyphHeight === 0 ? 0 : strlen($rows[0]);
        $originX = $element->position_x + intdiv(max(0, $element->width - $glyphWidth), 2);
        $originY = $element->position_y + intdiv(max(0, $element->height - $glyphHeight), 2);

        foreach ($rows as $rowIndex => $row) {
            $columns = strlen($row);

            for ($column = 0; $column < $columns; $column++) {
                if ($row[$column] !== '1') {
                    continue;
                }

                $x = $originX + $column;
                $y = $originY + $rowIndex;

                if (! $this->contains($element, $x, $y)) {
                    continue;
                }

                $buffer->set($x, $y, $color);
            }
        }
    }

    private function contains(ContentElement $element, int $x, int $y): bool
    {
        return $x >= $element->position_x
            && $y >= $element->position_y
            && $x < $element->position_x + $element->width
            && $y < $element->position_y + $element->height;
    }
}
