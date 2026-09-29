<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayStream;
use Illuminate\Support\Carbon;

/**
 * Starts or stops dynamic refresh when a content is queued for a display.
 */
final class DisplayStreamManager
{
    public function __construct(private DynamicDisplayRefresh $refresh) {}

    public function syncForQueuedContent(Display $display, Content $content, int $duration, ?Carbon $at = null): void
    {
        DisplayStream::query()->where('display_id', $display->id)->delete();

        $interval = $this->refresh->intervalSeconds($content);

        if ($interval === null) {
            return;
        }

        $moment = $at ?? now();

        DisplayStream::query()->create([
            'display_id' => $display->id,
            'content_id' => $content->id,
            'duration_seconds' => $duration,
            'refresh_interval_seconds' => $interval,
            'expires_at' => $moment->copy()->addSeconds($duration),
            'last_refreshed_at' => null,
        ]);
    }
}
