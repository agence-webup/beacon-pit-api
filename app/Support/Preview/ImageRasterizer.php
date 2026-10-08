<?php

namespace App\Support\Preview;

use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Converts an image of the storage into the pixels of an element of the panel.
 *
 * The image is flattened on black (a transparent area stays unlit), resized to the element with the chosen fit
 * and read back as `#RRGGBB` pixels, black ones left out. The result is cached until the file changes.
 *
 * Fits: `contain` (whole image, centered), `cover` (fills the element, the overflow is cropped), `fill`
 * (stretched to the element) and `none` (real size, centered, cropped if larger).
 */
final class ImageRasterizer
{
    public const Fits = ['contain', 'cover', 'fill', 'none'];

    /**
     * Largest file read, in bytes, largest side and largest area, in pixels: a bigger one is refused rather than
     * loaded. Decoded, a pixel takes 4 bytes and the picture is copied a few times (flattened, rotated, resized),
     * so 4 megapixels stay around 50 MB.
     */
    public const MaxBytes = 5 * 1024 * 1024;

    public const MaxSide = 2048;

    public const MaxPixels = 4_000_000;

    /**
     * @return list<array{0: int, 1: int, 2: string}>|null Pixels relative to the element, or null when the image
     *                                                     cannot be read (missing, not an image, too large).
     */
    public function pixels(string $path, int $width, int $height, string $fit, int $rotation = 0): ?array
    {
        $rotation = in_array($rotation, [90, 180, 270], true) ? $rotation : 0;

        if ($width < 1 || $height < 1 || ! extension_loaded('gd')) {
            return null;
        }

        $disk = Storage::disk((string) config('display.image_disk', 'local'));

        if (! $this->isSafePath($path) || ! $disk->exists($path)) {
            return null;
        }

        $fit = in_array($fit, self::Fits, true) ? $fit : 'contain';
        $key = 'display-image:'.sha1(implode('|', [$path, $disk->lastModified($path), $disk->size($path), $width, $height, $fit, $rotation]));

        $pixels = Cache::remember($key, now()->addDay(), fn (): ?array => $this->convert($disk->get($path), $width, $height, $fit, $rotation) ?? []);

        return $pixels === [] ? null : $pixels;
    }

    /**
     * Whether a picture of this size may be decoded.
     */
    public static function fitsInMemory(int $width, int $height): bool
    {
        return $width >= 1 && $height >= 1 && $width <= self::MaxSide && $height <= self::MaxSide && $width * $height <= self::MaxPixels;
    }

    /**
     * @return list<array{0: int, 1: int, 2: string}>|null
     */
    private function convert(?string $contents, int $width, int $height, string $fit, int $rotation = 0): ?array
    {
        if ($contents === null || $contents === '' || strlen($contents) > self::MaxBytes) {
            return null;
        }

        $size = @getimagesizefromstring($contents);

        if ($size === false || ! self::fitsInMemory($size[0], $size[1])) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if (! $source instanceof GdImage) {
            return null;
        }

        // GD turns counter-clockwise: the angle is negated to turn clockwise.
        if ($rotation !== 0) {
            $source = imagerotate($source, -$rotation, 0) ?: $source;
        }

        $flat = $this->flatten($source);
        $target = imagecreatetruecolor($width, $height);
        imagefill($target, 0, 0, 0x000000);

        [$sourceX, $sourceY, $sourceWidth, $sourceHeight, $targetX, $targetY, $targetWidth, $targetHeight] = $this->geometry(
            imagesx($flat),
            imagesy($flat),
            $width,
            $height,
            $fit,
        );

        imagecopyresampled($target, $flat, $targetX, $targetY, $sourceX, $sourceY, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

        $pixels = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($target, $x, $y) & 0xFFFFFF;

                if ($rgb !== 0) {
                    $pixels[] = [$x, $y, sprintf('#%06X', $rgb)];
                }
            }
        }

        return $pixels;
    }

    /**
     * The image drawn over black, so its transparent parts come out unlit.
     */
    private function flatten(GdImage $image): GdImage
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, 0x000000);
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }

    /**
     * The area of the source copied onto the area of the target.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int, 6: int, 7: int} Source x, y, width, height, target x, y, width, height.
     */
    private function geometry(int $sourceWidth, int $sourceHeight, int $width, int $height, string $fit): array
    {
        if ($fit === 'fill') {
            return [0, 0, $sourceWidth, $sourceHeight, 0, 0, $width, $height];
        }

        if ($fit === 'none') {
            $copyWidth = min($sourceWidth, $width);
            $copyHeight = min($sourceHeight, $height);

            return [
                intdiv($sourceWidth - $copyWidth, 2), intdiv($sourceHeight - $copyHeight, 2), $copyWidth, $copyHeight,
                intdiv($width - $copyWidth, 2), intdiv($height - $copyHeight, 2), $copyWidth, $copyHeight,
            ];
        }

        $scale = $fit === 'cover'
            ? max($width / $sourceWidth, $height / $sourceHeight)
            : min($width / $sourceWidth, $height / $sourceHeight);

        if ($fit === 'cover') {
            // The part of the source that stays visible once scaled.
            $visibleWidth = min($sourceWidth, (int) round($width / $scale));
            $visibleHeight = min($sourceHeight, (int) round($height / $scale));

            return [
                intdiv($sourceWidth - $visibleWidth, 2), intdiv($sourceHeight - $visibleHeight, 2), $visibleWidth, $visibleHeight,
                0, 0, $width, $height,
            ];
        }

        $drawWidth = max(1, min($width, (int) round($sourceWidth * $scale)));
        $drawHeight = max(1, min($height, (int) round($sourceHeight * $scale)));

        return [0, 0, $sourceWidth, $sourceHeight, intdiv($width - $drawWidth, 2), intdiv($height - $drawHeight, 2), $drawWidth, $drawHeight];
    }

    private function isSafePath(string $path): bool
    {
        return $path !== '' && ! str_contains($path, '..') && ! str_starts_with($path, '/') && ! str_contains($path, "\0");
    }
}
