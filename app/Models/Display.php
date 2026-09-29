<?php

namespace App\Models;

use Database\Factories\DisplayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Panneau LED physique piloté par un Raspberry Pi.
 *
 * Authentification WebSocket (à implémenter) :
 * - generateToken() : générer un secret, persister token_hash, retourner le token en clair une seule fois
 * - verifyToken(string $plainText) : comparer le token reçu au hash stocké
 */
#[Fillable([
    'user_id',
    'name',
    'identifier',
    'token_hash',
    'width',
    'height',
    'enabled',
    'last_seen_at',
])]
#[Hidden(['token_hash'])]
class Display extends Model
{
    /** @use HasFactory<DisplayFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_seen_at' => 'datetime',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function displayPlaylists(): HasMany
    {
        return $this->hasMany(DisplayPlaylist::class);
    }

    public function formattedDimensions(): string
    {
        return "{$this->width} × {$this->height}";
    }

    public function lastSeenLabel(): string
    {
        return $this->last_seen_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i')
            ?? 'Jamais connecté';
    }
}
