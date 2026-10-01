<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayStream;
use App\Support\Preview\PanelPreview;
use InvalidArgumentException;

/**
 * Shows a content on a display, or stops the display.
 *
 * Shared by the display:send command and the admin. The frame is queued and the
 * display:websocket process delivers it as soon as the panel is connected.
 */
final class DisplayBroadcaster
{
    public function __construct(
        private PanelPreview $preview,
        private DisplayStreamManager $streams,
        private DisplayFrameQueue $queue,
    ) {}

    /**
     * @param  int|null  $duration  Seconds, or null to keep the content until it is replaced.
     * @return array<string, mixed> The queued display payload.
     *
     * @throws DisplayBroadcastException
     */
    public function show(Display $display, Content $content, ?int $duration = null): array
    {
        if (! $display->enabled) {
            throw new DisplayBroadcastException("Display [{$display->identifier}] is disabled.");
        }

        if (! $content->enabled) {
            throw new DisplayBroadcastException("Content [{$content->name}] is disabled.");
        }

        if ($duration !== null && $duration < 1) {
            throw new DisplayBroadcastException('Duration must be a positive integer number of seconds.');
        }

        try {
            $payload = DisplayPayload::fromContent(
                $content,
                $this->preview->renderContent($content),
                $duration ?? DisplayPayload::InfiniteDuration,
            );
        } catch (InvalidArgumentException $exception) {
            throw new DisplayBroadcastException($exception->getMessage(), previous: $exception);
        }

        $this->queue->push($display->id, $payload);
        $this->streams->syncForQueuedContent($display, $content, $duration);

        return $payload;
    }

    /**
     * Forget the wanted state and blank the panel.
     */
    public function stop(Display $display): void
    {
        DisplayStream::query()->where('display_id', $display->id)->delete();
        $this->queue->clear($display->id);
    }
}
