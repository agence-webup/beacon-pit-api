<?php

namespace App\Models;

use App\Support\ContentElementType;
use App\Support\Preview\Panel;
use App\Support\Preview\PixelBuffer;
use Database\Factories\PixelArtFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A drawing kept as the lit cells of the 64×32 matrix, pushed by the pixel art website or drawn in the admin.
 *
 * Every push of the website is stored; the panel shows the most recent one ({@see latest()}).
 * A drawing made in the admin has a name and an author, and is shown by picking it.
 */
#[Fillable(['source', 'name', 'user_id', 'pixels'])]
class PixelArt extends Model
{
    /** @use HasFactory<PixelArtFactory> */
    use HasFactory;

    public const SourceWebsite = 'website';

    public const SourceAdmin = 'admin';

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

    /**
     * The most recent drawing pushed by the website: drawings made in the admin never count.
     */
    public static function latest(): ?self
    {
        return self::query()->where('source', self::SourceWebsite)->orderByDesc('id')->first();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDrawnInAdmin(): bool
    {
        return $this->source === self::SourceAdmin;
    }

    /**
     * Keeps the cells that are inside the matrix with a valid color; a cell given twice keeps its last color.
     *
     * @param  array<mixed>  $cells
     * @return list<array{0: int, 1: int, 2: string}>
     */
    public static function normalizeCells(array $cells): array
    {
        $kept = [];

        foreach ($cells as $cell) {
            if (! is_array($cell) || ! isset($cell[0], $cell[1], $cell[2]) || ! is_numeric($cell[0]) || ! is_numeric($cell[1])) {
                continue;
            }

            [$x, $y, $color] = [(int) $cell[0], (int) $cell[1], $cell[2]];

            if ($x < 0 || $y < 0 || $x >= Panel::Width || $y >= Panel::Height
                || ! is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
                continue;
            }

            $kept[$y * Panel::Width + $x] = [$x, $y, strtoupper($color)];
        }

        ksort($kept);

        return array_values($kept);
    }

    public function toBuffer(): PixelBuffer
    {
        $buffer = PixelBuffer::blank();

        foreach ($this->pixels as [$x, $y, $color]) {
            $buffer->set($x, $y, $color);
        }

        return $buffer;
    }

    /**
     * A copy owned by the given user, ready to be edited whatever the origin of this drawing.
     */
    public function duplicateFor(User $user): self
    {
        $name = $this->name === null ? 'Copie du dessin du site' : 'Copie de '.$this->name;

        return self::query()->create([
            'source' => self::SourceAdmin,
            'name' => mb_substr($name, 0, 100),
            'user_id' => $user->id,
            'pixels' => $this->pixels,
        ]);
    }

    /**
     * Names of the contents that show this very drawing.
     *
     * @return list<string>
     */
    public function contentNamesUsing(): array
    {
        return Content::query()
            ->whereIn('id', ContentElement::query()
                ->where('element_type', ContentElementType::PixelArt)
                ->where('data->pixel_art_id', $this->id)
                ->select('content_id'))
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    public function sourceLabel(): string
    {
        return $this->isDrawnInAdmin() ? 'Admin' : 'Site';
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

        return new self(['source' => self::SourceWebsite, 'pixels' => array_values($cells)]);
    }
}
