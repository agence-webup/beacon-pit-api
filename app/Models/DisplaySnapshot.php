<?php

namespace App\Models;

use App\Support\Preview\PixelBuffer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The pixels of one image shown on a panel, shared by every history entry that displayed it.
 */
#[Fillable(['hash', 'width', 'height', 'pixels'])]
class DisplaySnapshot extends Model
{
    use MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'pixels' => 'array',
        ];
    }

    public function buffer(): PixelBuffer
    {
        $buffer = new PixelBuffer($this->width, $this->height);

        foreach ($this->pixels as [$x, $y, $color]) {
            $buffer->set($x, $y, $color);
        }

        return $buffer;
    }

    public function histories(): HasMany
    {
        return $this->hasMany(DisplayHistory::class, 'snapshot_id');
    }

    /**
     * Images nothing refers to any more, once their history entries were pruned.
     *
     * @return Builder<DisplaySnapshot>
     */
    public function prunable(): Builder
    {
        return static::query()->whereDoesntHave('histories');
    }
}
