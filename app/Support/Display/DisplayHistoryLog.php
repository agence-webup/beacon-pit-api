<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\DisplayHistory;
use App\Models\DisplaySnapshot;
use App\Models\Playlist;

/**
 * Remembers each change of what a display shows, with the exact image, so it can be replayed.
 */
final class DisplayHistoryLog
{
    /**
     * @param  array<string, mixed>  $payload  A queued display message; anything else (clear, brightness) is ignored.
     */
    public function record(int $displayId, array $payload, string $source, ?Content $content = null, ?Playlist $playlist = null): ?DisplayHistory
    {
        if (($payload['type'] ?? null) !== 'display') {
            return null;
        }

        $pixels = $payload['pixels'];
        $snapshot = DisplaySnapshot::query()->firstOrCreate(
            ['hash' => sha1(json_encode([$payload['width'], $payload['height'], $pixels], JSON_THROW_ON_ERROR))],
            ['width' => $payload['width'], 'height' => $payload['height'], 'pixels' => $pixels],
        );

        return DisplayHistory::query()->create([
            'display_id' => $displayId,
            'snapshot_id' => $snapshot->id,
            'content_id' => $content?->id,
            'playlist_id' => $playlist?->id,
            'content_name' => $payload['name'] ?? $content?->name,
            'playlist_name' => $playlist?->name,
            'source' => $source,
            'mode' => $payload['mode'],
            'blink' => $payload['blink'] ?? null,
            'created_at' => now(),
        ]);
    }
}
