<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A free layout of widgets, positioned relatively (0–1) so it fits displays of any size.
 *
 * ref_width / ref_height only record the size it was drawn on.
 */
#[Fillable(['user_id', 'name', 'ref_width', 'ref_height', 'widgets'])]
class Composition extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ref_width' => 'integer',
            'ref_height' => 'integer',
            'widgets' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
