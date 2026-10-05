<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayHistory;
use App\Models\DisplayPlaylist;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use Illuminate\Support\Carbon;

/**
 * Records what a display is meant to show once a content or a playlist is queued for it.
 *
 * Without a duration it stays until something else replaces it. With a duration it is
 * temporary: it remembers what it covers so the panel goes back to it.
 */
final class DisplayStreamManager
{
    public function __construct(private DynamicDisplayRefresh $refresh) {}

    public function syncForQueuedContent(Display $display, Content $content, ?int $duration, ?Carbon $at = null): void
    {
        $this->sync($display, $content, null, null, $duration, $at ?? now());
    }

    /**
     * @param  PlaylistItem  $item  The item whose content was just queued.
     */
    public function syncForQueuedPlaylist(Display $display, Playlist $playlist, PlaylistItem $item, ?int $duration, ?Carbon $at = null, ?DisplayPlaylist $assignment = null): void
    {
        $this->sync($display, $item->content, $playlist, $item, $duration, $at ?? now(), $assignment);
    }

    /**
     * The panel now shows a replayed history entry: that exact image, kept as it is.
     */
    public function syncForReplay(Display $display, DisplayHistory $entry, ?int $duration, ?Carbon $at = null): void
    {
        $this->sync($display, null, null, null, $duration, $at ?? now(), replay: $entry);
    }

    private function sync(Display $display, ?Content $content, ?Playlist $playlist, ?PlaylistItem $item, ?int $duration, Carbon $moment, ?DisplayPlaylist $assignment = null, ?DisplayHistory $replay = null): void
    {
        $current = DisplayStream::query()->where('display_id', $display->id)->first();

        [$previousContentId, $previousPlaylistId, $previousExpiresAt, $previousHistoryId] = $duration === null
            ? [null, null, null, null]
            : $this->covered($current, $moment);

        DisplayStream::query()->updateOrCreate(
            ['display_id' => $display->id],
            [
                'source' => $assignment === null ? DisplayStream::Manual : DisplayStream::Scheduled,
                'display_playlist_id' => $assignment?->id,
                'content_id' => $content?->id,
                'display_history_id' => $replay?->id,
                'playlist_id' => $playlist?->id,
                'playlist_item_id' => $item?->id,
                'item_ends_at' => $item === null ? null : $moment->copy()->addSeconds($item->duration_seconds),
                'previous_content_id' => $previousContentId,
                'previous_history_id' => $previousHistoryId,
                'previous_playlist_id' => $previousPlaylistId,
                'previous_expires_at' => $previousExpiresAt,
                'duration_seconds' => $duration,
                'refresh_interval_seconds' => $content === null ? null : $this->refresh->intervalSeconds($content),
                'expires_at' => $duration === null ? null : $moment->copy()->addSeconds($duration),
                'last_refreshed_at' => null,
                'needs_refresh' => false,
            ],
        );
    }

    /**
     * What a new temporary display will cover, and until when it stays valid.
     *
     * @return array{0: int|null, 1: int|null, 2: Carbon|null, 3: int|null} Content id, playlist id, expiry, replayed history entry id.
     */
    private function covered(?DisplayStream $current, Carbon $moment): array
    {
        if ($current === null || $current->isExpired($moment)) {
            return [$current?->previous_content_id, $current?->previous_playlist_id, $current?->previous_expires_at, $current?->previous_history_id];
        }

        // The schedule starts the playlist again by itself: nothing to hand back.
        if ($current->source === DisplayStream::Scheduled) {
            return [null, null, null, null];
        }

        if ($current->previous_content_id !== null || $current->previous_history_id !== null) {
            return [$current->previous_content_id, $current->previous_playlist_id, $current->previous_expires_at, $current->previous_history_id];
        }

        return $current->expires_at === null
            ? [$current->content_id, $current->playlist_id, null, $current->display_history_id]
            : [null, null, null, null];
    }
}
