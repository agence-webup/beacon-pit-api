<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\ContentElement;
use App\Models\DisplayEvent;
use App\Models\DisplayStream;

/**
 * Tells the displays showing a content that it changed or disappeared.
 *
 * Rendering is left to the WebSocket process, so several saves in a row
 * (a content then its elements) result in a single new frame.
 */
final class DisplayStreamInvalidator
{
    public function __construct(
        private DisplayFrameQueue $queue,
        private DisplayEventLog $events,
    ) {}

    public function contentSaved(Content $content): void
    {
        $this->markStale($content->id);
    }

    public function elementChanged(ContentElement $element): void
    {
        $this->markStale($element->content_id);
    }

    /**
     * Blank the panel now rather than leave the last image until the refresher notices.
     * A playlist stream is left alone: it moves on to its next item.
     */
    public function contentDeleting(Content $content): void
    {
        DisplayStream::query()
            ->where('content_id', $content->id)
            ->whereNull('playlist_id')
            ->get()
            ->each(function (DisplayStream $stream) use ($content): void {
                $this->queue->clear((int) $stream->display_id);
                $this->events->record((int) $stream->display_id, DisplayEvent::Removed, $content->name, 'Contenu supprimé');
                $stream->delete();
            });
    }

    private function markStale(int $contentId): void
    {
        DisplayStream::query()
            ->where('content_id', $contentId)
            ->update(['needs_refresh' => true]);
    }
}
