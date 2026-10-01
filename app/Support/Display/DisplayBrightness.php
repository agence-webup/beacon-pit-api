<?php

namespace App\Support\Display;

use App\Models\Display;
use Illuminate\Support\Carbon;

/**
 * Keeps the panel at the brightness of its display ({@see Display::effectiveBrightness()}).
 *
 * The node starts at full brightness and only changes when told to, so a brightness is queued
 * when the effective value differs from the one last sent, and again when the panel reconnects.
 */
final class DisplayBrightness
{
    /** The brightness of a node that was never told otherwise. */
    private const Default = 100;

    public function __construct(private DisplayFrameQueue $queue) {}

    /**
     * Queue the brightness when it changed since the last one sent (settings edited, night window crossed).
     *
     * @return int Number of messages queued.
     */
    public function sync(Display $display, ?Carbon $at = null): int
    {
        $brightness = $display->effectiveBrightness($at);

        if ($brightness === ($display->applied_brightness ?? self::Default)) {
            return 0;
        }

        return $this->queueFor($display, $brightness);
    }

    /**
     * A panel just (re)connected: it may have restarted, or kept a brightness this server no longer wants.
     *
     * @return int Number of messages queued.
     */
    public function resend(Display $display, ?Carbon $at = null): int
    {
        $brightness = $display->effectiveBrightness($at);

        if ($brightness === self::Default && ($display->applied_brightness ?? self::Default) === self::Default) {
            return 0;
        }

        return $this->queueFor($display, $brightness);
    }

    private function queueFor(Display $display, int $brightness): int
    {
        $this->queue->pushBrightness($display->id, $brightness);
        $display->forceFill(['applied_brightness' => $brightness])->saveQuietly();

        return 1;
    }
}
