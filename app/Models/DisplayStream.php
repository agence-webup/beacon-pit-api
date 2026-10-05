<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a display currently shows: its wanted state.
 *
 * A null {@see expires_at} means the content stays until something else replaces it.
 * A stream can also replay a {@see history} entry: it then has no content and its image never changes.
 * A stream can also play a playlist: {@see content_id} is then the current item's content and
 * {@see item_ends_at} says when to move on to the next one.
 * A temporary content remembers the {@see previous_content_id} it covers so the
 * panel can go back to it. The WebSocket process re-renders the content when it is
 * edited ({@see needs_refresh}) or when its refresh interval elapses.
 */
#[Fillable([
    'display_id',
    'source',
    'display_playlist_id',
    'content_id',
    'display_history_id',
    'playlist_id',
    'playlist_item_id',
    'item_ends_at',
    'previous_content_id',
    'previous_history_id',
    'previous_playlist_id',
    'previous_expires_at',
    'duration_seconds',
    'refresh_interval_seconds',
    'expires_at',
    'last_refreshed_at',
    'needs_refresh',
])]
class DisplayStream extends Model
{
    /** Sent by hand, from the admin or display:send. It wins over the schedule. */
    public const Manual = 'manual';

    /** Started by a playlist assignment ({@see DisplayPlaylist}). */
    public const Scheduled = 'scheduled';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'refresh_interval_seconds' => 'integer',
            'expires_at' => 'datetime',
            'last_refreshed_at' => 'datetime',
            'previous_expires_at' => 'datetime',
            'item_ends_at' => 'datetime',
            'needs_refresh' => 'boolean',
        ];
    }

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class);
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * The history entry being replayed: its image is shown as it was, not re-rendered from a content.
     */
    public function history(): BelongsTo
    {
        return $this->belongsTo(DisplayHistory::class, 'display_history_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DisplayPlaylist::class, 'display_playlist_id');
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    public function playlistItem(): BelongsTo
    {
        return $this->belongsTo(PlaylistItem::class);
    }

    public function previousContent(): BelongsTo
    {
        return $this->belongsTo(Content::class, 'previous_content_id');
    }

    /**
     * The replayed history entry a temporary display covers.
     */
    public function previousHistory(): BelongsTo
    {
        return $this->belongsTo(DisplayHistory::class, 'previous_history_id');
    }

    public function isExpired(?Carbon $at = null): bool
    {
        $moment = $at ?? now();

        return $this->expires_at !== null && $moment->greaterThanOrEqualTo($this->expires_at);
    }

    public function markRefreshed(?Carbon $at = null): void
    {
        $this->forceFill([
            'last_refreshed_at' => $at ?? now(),
        ])->save();
    }
}
