<?php

namespace App\Support\Display;

use App\Models\DisplayEvent;
use App\Models\DisplayHistory;

/**
 * Writes the display events shown in the admin activity feed.
 */
final class DisplayEventLog
{
    public function record(int $displayId, string $type, ?string $contentName = null, ?string $message = null, ?DisplayHistory $history = null): void
    {
        DisplayEvent::query()->create([
            'display_id' => $displayId,
            'type' => $type,
            'content_name' => $contentName,
            'message' => $message,
            'display_history_id' => $history?->id,
            'created_at' => now(),
        ]);
    }
}
