<?php

namespace App\Models;

use Database\Factories\ContentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Unité d'affichage composée d'éléments graphiques ({@see ContentElement}).
 *
 * Ne représente ni un écran (Display) ni un pixel : c'est un contenu réutilisable
 * que Laravel pourra envoyer au Raspberry via playlist / WebSocket (à venir).
 */
#[Fillable([
    'name',
    'content_type',
    'enabled',
    'description',
])]
class Content extends Model
{
    /** @use HasFactory<ContentFactory> */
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

    public function elements(): HasMany
    {
        return $this->hasMany(ContentElement::class)->orderBy('sort_order');
    }

    public function playlistItems(): HasMany
    {
        return $this->hasMany(PlaylistItem::class);
    }
}
