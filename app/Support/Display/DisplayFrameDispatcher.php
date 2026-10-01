<?php

namespace App\Support\Display;

use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use Illuminate\Support\Facades\Log;

/**
 * Writes pending display frames onto the sockets of connected panels.
 */
final class DisplayFrameDispatcher
{
    public function __construct(
        private DisplayConnectionRegistry $connections,
        private DisplayEventLog $events,
    ) {}

    public function flush(): int
    {
        $sent = 0;

        $frames = DisplayFrame::query()
            ->where('status', DisplayFrame::Pending)
            ->orderBy('id')
            ->get();

        foreach ($frames as $frame) {
            $payload = $frame->payload;

            if (! is_array($payload) || ! in_array($payload['type'] ?? null, ['display', 'clear', 'brightness'], true)) {
                $this->reject($frame, 'Invalid queued payload');

                continue;
            }

            $connection = $this->connections->get((int) $frame->display_id);

            if ($connection === null || ! $connection->sendMessage($payload)) {
                continue;
            }

            $frame->forceFill([
                'status' => DisplayFrame::Sent,
                'sent_at' => now(),
            ])->save();

            Log::info('Display frame sent', [
                'display_id' => $frame->display_id,
                'id' => $frame->frame_id,
                'name' => $payload['name'] ?? null,
                'pixels' => is_array($payload['pixels'] ?? null) ? count($payload['pixels']) : 0,
            ]);

            $this->touchStream((int) $frame->display_id);

            $sent++;
        }

        return $sent;
    }

    private function touchStream(int $displayId): void
    {
        $stream = DisplayStream::query()->where('display_id', $displayId)->first();

        $stream?->markRefreshed();
    }

    private function reject(DisplayFrame $frame, string $message): void
    {
        $frame->forceFill([
            'status' => DisplayFrame::Rejected,
            'error_message' => $message,
        ])->save();

        $this->events->record((int) $frame->display_id, DisplayEvent::Error, null, $message);

        Log::warning('Display frame rejected', [
            'display_id' => $frame->display_id,
            'id' => $frame->frame_id,
            'message' => $message,
        ]);
    }
}
