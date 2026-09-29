<?php

namespace App\Support\Display;

use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Support\Preview\PanelPreview;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Queues freshly rendered display frames for active dynamic streams.
 */
final class DisplayStreamRefresher
{
    public function __construct(private PanelPreview $preview) {}

    public function refreshDue(?Carbon $at = null): int
    {
        $moment = $at ?? now();
        $queued = 0;

        $streams = DisplayStream::query()->with('content')->get();

        foreach ($streams as $stream) {
            if ($stream->isExpired($moment)) {
                $stream->delete();

                continue;
            }

            if ($stream->last_refreshed_at === null) {
                continue;
            }

            if ($this->hasPendingFrame((int) $stream->display_id)) {
                continue;
            }

            $nextAt = $stream->last_refreshed_at->copy()->addSeconds($stream->refresh_interval_seconds);

            if ($moment->lt($nextAt)) {
                continue;
            }

            $content = $stream->content;

            if ($content === null || ! $content->enabled) {
                $stream->delete();

                continue;
            }

            try {
                $payload = DisplayPayload::fromContent(
                    $content,
                    $this->preview->renderContent($content, $moment),
                    $stream->duration_seconds,
                );
            } catch (InvalidArgumentException) {
                $stream->delete();

                continue;
            }

            DisplayFrame::query()->create([
                'display_id' => $stream->display_id,
                'frame_id' => $payload['id'],
                'payload' => $payload,
                'status' => DisplayFrame::Pending,
            ]);

            $queued++;
        }

        return $queued;
    }

    private function hasPendingFrame(int $displayId): bool
    {
        return DisplayFrame::query()
            ->where('display_id', $displayId)
            ->where('status', DisplayFrame::Pending)
            ->exists();
    }
}
