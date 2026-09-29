<?php

namespace App\Models;

use App\Support\Modules\ModuleSettings;
use Database\Factories\ContentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Unité d'affichage composée d'éléments graphiques ({@see ContentElement}).
 *
 * Ne représente ni un écran (Display) ni un pixel : c'est un contenu réutilisable
 * que Laravel envoie au Raspberry comme une trame display. L'enchaînement
 * des playlists viendra ensuite.
 *
 * Un contenu issu d'un module mémorise ses paramètres dans {@see $settings}
 * afin de régénérer ses éléments sans les éditer un par un.
 */
#[Fillable([
    'name',
    'content_type',
    'enabled',
    'description',
    'settings',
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
            'settings' => 'array',
        ];
    }

    public function moduleSettings(): ?ModuleSettings
    {
        return ModuleSettings::fromArray($this->settings);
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
