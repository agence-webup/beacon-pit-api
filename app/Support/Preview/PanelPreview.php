<?php

namespace App\Support\Preview;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentElementType;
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
        private BitmapFont $font,
        private BitmapIcon $icons,
    ) {}

    /**
     * @param  iterable<ContentElement>  $elements
     */
    public function render(iterable $elements, ?CarbonInterface $at = null): PixelBuffer
    {
        $buffer = PixelBuffer::blank();
        $moment = $at ?? Carbon::now();

        foreach ($elements as $element) {
            $this->paint($buffer, $element, $moment);
        }

        return $buffer;
    }

    public function renderContent(Content $content, ?CarbonInterface $at = null): PixelBuffer
    {
        $content->load('elements');

        return $this->render($content->elements, $at);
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

        $scale = $this->scale($element);
        $color = $this->color($element);
        $textWidth = $this->font->measure($text, $scale);
        $glyphHeight = BitmapFont::Height * $scale;
        $cursorX = $this->alignedX($element, $textWidth);
        $cursorY = $element->position_y + intdiv(max(0, $element->height - $glyphHeight), 2);

        $length = Str::length($text);

        for ($index = 0; $index < $length; $index++) {
            $this->drawGlyph(
                $buffer,
                $element,
                $this->font->rows(Str::substr($text, $index, 1)),
                $cursorX,
                $cursorY,
                $scale,
                $color,
            );
            $cursorX += BitmapFont::Advance * $scale;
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
        $size = is_array($element->data) ? ($element->data['size'] ?? 8) : 8;
        $size = is_numeric($size) ? (int) $size : 8;

        return max(1, intdiv($size, Panel::LineBox));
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
