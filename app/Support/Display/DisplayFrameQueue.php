<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayFrame;

/**
 * Queues protocol v1 messages (display, clear or brightness) for the WebSocket process to send.
 */
final class DisplayFrameQueue
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  bool  $alertOverlay  Set by {@see DisplayAlertOverlay} for its own frames.
     * @return DisplayFrame|null Null when the frame was dropped: a panel showing an alert only receives the alert.
     */
    public function push(int $displayId, array $payload, bool $replacePending = false, bool $alertOverlay = false): ?DisplayFrame
    {
        if (! $alertOverlay && $this->coveredByAlert($displayId, $payload)) {
            return null;
        }

        if ($replacePending) {
            // Only what is shown is replaced. A brightness waiting for the panel is not a picture: dropping it here
            // would lose it for good, as the display is already recorded as being at that brightness.
            DisplayFrame::query()
                ->where('display_id', $displayId)
                ->where('status', DisplayFrame::Pending)
                ->whereIn('payload->type', ['display', 'clear'])
                ->delete();
        }

        return DisplayFrame::query()->create([
            'display_id' => $displayId,
            'frame_id' => $payload['id'],
            'payload' => $payload,
            'status' => DisplayFrame::Pending,
        ]);
    }

    /**
     * Queue a brightness change; a brightness still waiting for the panel is obsolete and dropped.
     */
    public function pushBrightness(int $displayId, int $brightness): ?DisplayFrame
    {
        DisplayFrame::query()
            ->where('display_id', $displayId)
            ->where('status', DisplayFrame::Pending)
            ->where('payload->type', 'brightness')
            ->delete();

        return $this->push($displayId, DisplayPayload::brightness($brightness));
    }

    /**
     * Blank the panel, fading to black unless told otherwise.
     *
     * @param  array<string, mixed>|null  $transition
     */
    public function clear(int $displayId, ?array $transition = null): ?DisplayFrame
    {
        return $this->push($displayId, DisplayPayload::clear(transition: $transition ?? DisplayTransition::defaultFor($displayId)), replacePending: true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function coveredByAlert(int $displayId, array $payload): bool
    {
        return in_array($payload['type'] ?? null, ['display', 'clear'], true)
            && Display::query()->whereKey($displayId)->whereNotNull('alert_id')->exists();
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
            ->where('payload->type', '!=', 'brightness')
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
