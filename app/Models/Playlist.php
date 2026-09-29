<?php

namespace App\Models;

use Database\Factories\PlaylistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Séquence ordonnée de {@see Content} à afficher successivement sur un display via {@see DisplayPlaylist}.
 */
#[Fillable([
    'name',
    'description',
    'enabled',
])]
class Playlist extends Model
{
    /** @use HasFactory<PlaylistFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlaylistItem::class)->orderBy('order');
    }

    public function displayPlaylists(): HasMany
    {
        return $this->hasMany(DisplayPlaylist::class);
    }
}
