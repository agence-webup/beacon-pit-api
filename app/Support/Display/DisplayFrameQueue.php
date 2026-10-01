<?php

namespace App\Support\Display;

use App\Models\DisplayFrame;

/**
 * Queues protocol v1 messages (display or clear) for the WebSocket process to send.
 */
final class DisplayFrameQueue
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function push(int $displayId, array $payload, bool $replacePending = false): DisplayFrame
    {
        if ($replacePending) {
            DisplayFrame::query()
                ->where('display_id', $displayId)
                ->where('status', DisplayFrame::Pending)
                ->delete();
        }

        return DisplayFrame::query()->create([
            'display_id' => $displayId,
            'frame_id' => $payload['id'],
            'payload' => $payload,
            'status' => DisplayFrame::Pending,
        ]);
    }

    public function clear(int $displayId): DisplayFrame
    {
        return $this->push($displayId, DisplayPayload::clear(), replacePending: true);
    }

    /**
     * The pixels of the newest message queued for this display, or null when it is a clear or none exists.
     *
     * @return list<array{0: int, 1: int, 2: string}>|null
     */
    public function lastPixels(int $displayId): ?array
    {
        $payload = DisplayFrame::query()
            ->where('display_id', $displayId)
            ->orderByDesc('id')
            ->value('payload');

        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }

        if (! is_array($payload) || ($payload['type'] ?? null) !== 'display') {
            return null;
        }

        return is_array($payload['pixels'] ?? null) ? $payload['pixels'] : null;
    }
}
