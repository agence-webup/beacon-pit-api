<?php

namespace App\Models;

use Database\Factories\DisplayPlaylistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Affectation d'une {@see Playlist} sur un {@see Display} (planification et priorité à venir).
 */
#[Fillable([
    'display_id',
    'playlist_id',
    'starts_at',
    'ends_at',
    'priority',
    'enabled',
])]
class DisplayPlaylist extends Model
{
    /** @use HasFactory<DisplayPlaylistFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'priority' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class);
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }
}
