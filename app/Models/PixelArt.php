<?php

namespace App\Models;

use App\Support\Preview\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A drawing pushed by the pixel art website, kept as the lit cells of the 64×32 matrix.
 *
 * Every push is stored; the panel shows the most recent one ({@see latest()}).
 */
#[Fillable(['pixels'])]
class PixelArt extends Model
{
    protected $table = 'pixel_arts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pixels' => 'array',
        ];
    }

    public static function latest(): ?self
    {
        return self::query()->orderByDesc('id')->first();
    }

    /**
     * Builds a drawing from the website payload. A cell sent twice keeps its last color.
     *
     * @param  list<array{x: int, y: int, r: int, g: int, b: int}>  $drawing
     */
    public static function fromDrawing(array $drawing): self
    {
        $cells = [];

        foreach ($drawing as $pixel) {
            $cells[$pixel['y'] * Panel::Width + $pixel['x']] = [
                $pixel['x'],
                $pixel['y'],
                sprintf('#%02X%02X%02X', $pixel['r'], $pixel['g'], $pixel['b']),
            ];
        }

        ksort($cells);

        return new self(['pixels' => array_values($cells)]);
    }
}
