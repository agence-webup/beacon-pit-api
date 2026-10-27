<?php

namespace App\Rules;

use App\Support\Preview\ImageRasterizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A picture the panel can show, judged on its bytes and not on its name or its declared type.
 *
 * A small file can decompress into hundreds of megapixels and exhaust the memory of the server that draws it, so
 * the size in pixels is bounded as strictly as the size in bytes. Only PNG, JPEG, GIF and WebP are accepted: no SVG
 * or other format that can carry scripts or external references.
 */
final class DisplayImage implements ValidationRule
{
    /** @var list<int> */
    private const Types = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP];

    /**
     * The refusal text, in the language of the user.
     */
    public static function message(): string
    {
        return __('PNG, JPEG, GIF ou WebP, 2 Mo et :max pixels de côté maximum.', ['max' => ImageRasterizer::MaxSide]);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::accepts($value)) {
            $fail(self::message());
        }
    }

    public static function accepts(mixed $file): bool
    {
        if (! $file instanceof UploadedFile && ! (is_object($file) && method_exists($file, 'getRealPath'))) {
            return false;
        }

        $path = $file->getRealPath();

        if (! is_string($path) || ! is_file($path) || filesize($path) > 2 * 1024 * 1024) {
            return false;
        }

        $size = @getimagesize($path);

        return $size !== false
            && in_array($size[2], self::Types, true)
            && ImageRasterizer::fitsInMemory($size[0], $size[1]);
    }
}
