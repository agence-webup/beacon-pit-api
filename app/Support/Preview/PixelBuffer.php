<?php

namespace App\Support\Preview;

/**
 * Raster image of one LED panel. An empty cell is an unlit pixel.
 */
final class PixelBuffer
{
    /**
     * @var list<list<string|null>>
     */
    private array $pixels;

    public function __construct(
        public int $width = Panel::Width,
        public int $height = Panel::Height,
    ) {
        $this->pixels = array_fill(0, $this->height, array_fill(0, $this->width, null));
    }

    public static function blank(): self
    {
        return new self;
    }

    public function set(int $x, int $y, string $color): void
    {
        if ($x < 0 || $y < 0 || $x >= $this->width || $y >= $this->height) {
            return;
        }

        $normalized = self::normalizeColor($color);

        if ($normalized === null) {
            return;
        }

        $this->pixels[$y][$x] = $normalized;
    }

    public function get(int $x, int $y): ?string
    {
        if ($x < 0 || $y < 0 || $x >= $this->width || $y >= $this->height) {
            return null;
        }

        return $this->pixels[$y][$x];
    }

    /**
     * Lit cells as protocol v1 pixels. Empty cells are omitted so the panel keeps them black.
     *
     * @return list<array{0: int, 1: int, 2: string}>
     */
    public function litPixels(): array
    {
        $pixels = [];

        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                $color = $this->pixels[$y][$x];

                if (! is_string($color)) {
                    continue;
                }

                $pixels[] = [$x, $y, $color];
            }
        }

        return $pixels;
    }

    public function toSvg(?int $displayWidth = null, ?int $displayHeight = null): string
    {
        $rects = '';

        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                $color = $this->pixels[$y][$x];

                if ($color === null) {
                    continue;
                }

                $rects .= sprintf(
                    '<rect x="%d" y="%d" width="1" height="1" fill="%s"/>',
                    $x,
                    $y,
                    htmlspecialchars($color, ENT_QUOTES),
                );
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" width="%4$d" height="%5$d" shape-rendering="crispEdges"><rect width="%1$d" height="%2$d" fill="#000000"/>%3$s</svg>',
            $this->width,
            $this->height,
            $rects,
            $displayWidth ?? $this->width,
            $displayHeight ?? $this->height,
        );
    }

    private static function normalizeColor(string $color): ?string
    {
        $color = strtoupper(trim($color));

        if (preg_match('/^#?[0-9A-F]{6}$/', $color) !== 1) {
            return null;
        }

        return str_starts_with($color, '#') ? $color : '#'.$color;
    }
}
