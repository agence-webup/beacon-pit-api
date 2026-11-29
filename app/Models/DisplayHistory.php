<?php

namespace App\Models;

use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One change of what a display shows, with the exact image sent so it can be replayed later.
 *
 * Only changes are kept: a clock or the weather re-rendering the same content is not a new display.
 * Entries older than `display.history_retention_days` are pruned, unless a panel is still showing them.
 */
#[Fillable([
    'display_id',
    'snapshot_id',
    'content_id',
    'playlist_id',
    'content_name',
    'playlist_name',
    'source',
    'mode',
    'blink',
    'created_at',
])]
class DisplayHistory extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Sent by hand, from the admin or display:send. */
    public const Manual = 'manual';

    /** An item of a playlist sent by hand came up. */
    public const Playlist = 'playlist';

    /** A scheduled playlist started or moved to its next item. */
    public const Scheduled = 'scheduled';

    /** A temporary display ended and the panel went back to what it covered. */
    public const Restored = 'restored';

    /** An alert raised by a sender took over the panel. */
    public const Alert = 'alert';

    /** Sent again from the history. */
    public const Replay = 'replay';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'blink' => 'array'];
    }

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(DisplaySnapshot::class, 'snapshot_id');
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    public function streams(): HasMany
    {
        return $this->hasMany(DisplayStream::class);
    }

    public function coveredStreams(): HasMany
    {
        return $this->hasMany(DisplayStream::class, 'previous_history_id');
    }

    /**
     * @return Builder<DisplayHistory>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('created_at', '<', now()->subDays((int) Settings::get('history.retention_days')))
            ->whereDoesntHave('streams')
            ->whereDoesntHave('coveredStreams');
    }

    /**
     * @return array<string, string>
     */
    public static function sources(): array
    {
        return [
            self::Manual => __('Envoi manuel'),
            self::Playlist => __('Playlist'),
            self::Scheduled => __('Playlist programmée'),
            self::Restored => __('Retour au contenu'),
            self::Replay => __('Rejeu'),
            self::Alert => __('Alerte'),
        ];
    }

    public static function sourceLabel(string $source): string
    {
        return self::sources()[$source] ?? $source;
    }
}
