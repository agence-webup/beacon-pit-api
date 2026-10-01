<?php

namespace App\Models;

use Database\Factories\DisplayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Panneau LED physique piloté par un Raspberry Pi.
 *
 * Le token WebSocket est émis par {@see generateToken()} et n'est conservé
 * que sous forme de hash. {@see verifyToken()} compare le secret reçu.
 */
#[Fillable([
    'user_id',
    'name',
    'identifier',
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

    public function frames(): HasMany
    {
        return $this->hasMany(DisplayFrame::class);
    }

    public function stream(): HasOne
    {
        return $this->hasOne(DisplayStream::class);
    }

    /**
     * A panel is online while it keeps answering the WebSocket pings (a few intervals of tolerance).
     */
    public static function onlineThreshold(): Carbon
    {
        return now()->subSeconds(max(1, (int) config('display.websocket.ping_interval', 30)) * 3);
    }

    /**
     * @param  Builder<Display>  $query
     */
    #[Scope]
    protected function online(Builder $query): void
    {
        $query->where('enabled', true)->where('last_seen_at', '>=', self::onlineThreshold());
    }

    public function isOnline(): bool
    {
        return $this->enabled && $this->last_seen_at?->greaterThanOrEqualTo(self::onlineThreshold()) === true;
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

    public function generateToken(): string
    {
        $plainText = Str::random(40);

        $this->forceFill([
            'token_hash' => hash('sha256', $plainText),
        ])->save();

        return $plainText;
    }

    public function verifyToken(string $plainText): bool
    {
        $known = $this->token_hash;
        $given = hash('sha256', $plainText);

        if (! is_string($known) || strlen($known) !== strlen($given)) {
            return false;
        }

        return hash_equals($known, $given);
    }
}
