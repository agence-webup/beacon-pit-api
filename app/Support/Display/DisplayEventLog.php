<?php

namespace App\Support\Display;

use App\Models\DisplayEvent;

/**
 * Writes the display events shown in the admin activity feed.
 */
final class DisplayEventLog
{
    public function record(int $displayId, string $type, ?string $contentName = null, ?string $message = null): void
    {
        DisplayEvent::query()->create([
            'display_id' => $displayId,
            'type' => $type,
            'content_name' => $contentName,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
