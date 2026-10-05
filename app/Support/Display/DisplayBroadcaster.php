<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayPlaylist;
use App\Models\DisplayStream;
use App\Models\Playlist;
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
        private DisplayEventLog $events,
        private PlaylistPlayer $playlists,
        private PlaylistAssignments $assignments,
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
                transition: DisplayTransition::default(),
            );
        } catch (InvalidArgumentException $exception) {
            throw new DisplayBroadcastException($exception->getMessage(), previous: $exception);
        }

        $this->queue->push($display->id, $payload);
        $this->streams->syncForQueuedContent($display, $content, $duration);
        $this->events->record(
            $display->id,
            DisplayEvent::Shown,
            $content->name,
            $duration === null ? 'Jusqu’au prochain contenu' : "Pendant {$duration} s",
        );

        return $payload;
    }

    /**
     * Play a playlist on a display: its items in order, each for its own duration, in a loop.
     *
     * @param  int|null  $duration  Seconds for the whole playlist, or null to keep it until it is replaced.
     * @return array<string, mixed> The queued payload of the first item.
     *
     * @throws DisplayBroadcastException
     */
    public function showPlaylist(Display $display, Playlist $playlist, ?int $duration = null, ?DisplayPlaylist $assignment = null): array
    {
        if (! $display->enabled) {
            throw new DisplayBroadcastException("Display [{$display->identifier}] is disabled.");
        }

        if (! $playlist->enabled) {
            throw new DisplayBroadcastException("Playlist [{$playlist->name}] is disabled.");
        }

        if ($duration !== null && $duration < 1) {
            throw new DisplayBroadcastException('Duration must be a positive integer number of seconds.');
        }

        $item = $this->playlists->first($playlist);

        if ($item === null) {
            throw new DisplayBroadcastException("Playlist [{$playlist->name}] has no enabled item with an enabled content.");
        }

        try {
            $payload = DisplayPayload::fromContent(
                $item->content,
                $this->preview->renderContent($item->content),
                $item->duration_seconds,
                transition: DisplayTransition::forPlaylistStart($item),
            );
        } catch (InvalidArgumentException $exception) {
            throw new DisplayBroadcastException($exception->getMessage(), previous: $exception);
        }

        $this->queue->push($display->id, $payload);
        $this->streams->syncForQueuedPlaylist($display, $playlist, $item, $duration, assignment: $assignment);
        $this->events->record(
            $display->id,
            DisplayEvent::Shown,
            $playlist->name,
            $assignment !== null
                ? 'Playlist programmée'
                : 'Playlist — '.($duration === null ? 'jusqu’au prochain contenu' : "pendant {$duration} s"),
        );

        return $payload;
    }

    /**
     * Forget the wanted state and blank the panel.
     */
    public function stop(Display $display): void
    {
        DisplayStream::query()->where('display_id', $display->id)->delete();
        $this->events->record($display->id, DisplayEvent::Stopped);

        // The scheduled playlist starts again by itself, so there is no need to blank the panel first.
        if ($this->assignments->activeFor($display) === null) {
            $this->queue->clear($display->id);
        }
    }
}
