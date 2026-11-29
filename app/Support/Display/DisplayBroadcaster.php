<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayHistory;
use App\Models\DisplayPlaylist;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Support\Locale;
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
        private DisplayHistoryLog $history,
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
            throw new DisplayBroadcastException(__('Le panneau « :name » est désactivé.', ['name' => $display->name]));
        }

        if (! $content->enabled) {
            throw new DisplayBroadcastException(__('Le contenu « :name » est désactivé.', ['name' => $content->name]));
        }

        if ($duration !== null && $duration < 1) {
            throw new DisplayBroadcastException(__('La durée doit être un nombre entier de secondes, supérieur à zéro.'));
        }

        try {
            $payload = Locale::using($display->effectiveLocale(), fn (): array => DisplayPayload::fromContent(
                $content,
                $this->preview->renderContent($content),
                $duration ?? DisplayPayload::InfiniteDuration,
                transition: DisplayTransition::defaultFor($display),
            ));
        } catch (InvalidArgumentException $exception) {
            throw new DisplayBroadcastException($exception->getMessage(), previous: $exception);
        }

        $this->queue->push($display->id, $payload);
        $entry = $this->history->record($display->id, $payload, DisplayHistory::Manual, $content);
        $this->streams->syncForQueuedContent($display, $content, $duration);
        $this->events->record(
            $display->id,
            DisplayEvent::Shown,
            $content->name,
            ($duration === null ? 'Jusqu’au prochain contenu' : "Pendant {$duration} s").' — '.DisplayTransition::describe($payload['transition'] ?? null),
            $entry,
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
            throw new DisplayBroadcastException(__('Le panneau « :name » est désactivé.', ['name' => $display->name]));
        }

        if (! $playlist->enabled) {
            throw new DisplayBroadcastException(__('La playlist « :name » est désactivée.', ['name' => $playlist->name]));
        }

        if ($duration !== null && $duration < 1) {
            throw new DisplayBroadcastException(__('La durée doit être un nombre entier de secondes, supérieur à zéro.'));
        }

        $item = $this->playlists->first($playlist);

        if ($item === null) {
            throw new DisplayBroadcastException(__('La playlist « :name » n’a aucun élément activé avec un contenu activé.', ['name' => $playlist->name]));
        }

        try {
            $payload = DisplayPayload::fromContent(
                $item->content,
                $this->preview->renderContent($item->content),
                $item->duration_seconds,
                transition: DisplayTransition::forPlaylistStart($item, $display),
            );
        } catch (InvalidArgumentException $exception) {
            throw new DisplayBroadcastException($exception->getMessage(), previous: $exception);
        }

        $this->queue->push($display->id, $payload);
        $entry = $this->history->record(
            $display->id,
            $payload,
            $assignment === null ? DisplayHistory::Manual : DisplayHistory::Scheduled,
            $item->content,
            $playlist,
        );
        $this->streams->syncForQueuedPlaylist($display, $playlist, $item, $duration, assignment: $assignment);
        $this->events->record(
            $display->id,
            DisplayEvent::Shown,
            $playlist->name,
            $assignment !== null
                ? 'Playlist programmée'
                : 'Playlist — '.($duration === null ? 'jusqu’au prochain contenu' : "pendant {$duration} s").' — '.DisplayTransition::describe($payload['transition'] ?? null),
            $entry,
        );

        return $payload;
    }

    /**
     * Show a history entry again: the exact image that was sent, as a fixed display like a manual send.
     *
     * @param  int|null  $duration  Seconds, or null to keep the image until it is replaced.
     * @return array<string, mixed> The queued display payload.
     *
     * @throws DisplayBroadcastException
     */
    public function replay(Display $display, DisplayHistory $entry, ?int $duration = null): array
    {
        if (! $display->enabled) {
            throw new DisplayBroadcastException(__('Le panneau « :name » est désactivé.', ['name' => $display->name]));
        }

        if ($duration !== null && $duration < 1) {
            throw new DisplayBroadcastException(__('La durée doit être un nombre entier de secondes, supérieur à zéro.'));
        }

        try {
            $payload = DisplayPayload::fromHistory(
                $entry,
                $duration ?? DisplayPayload::InfiniteDuration,
                DisplayTransition::defaultFor($display),
            );
        } catch (InvalidArgumentException $exception) {
            throw new DisplayBroadcastException($exception->getMessage(), previous: $exception);
        }

        $this->queue->push($display->id, $payload);
        $replayed = $this->history->record($display->id, $payload, DisplayHistory::Replay, $entry->content, $entry->playlist);
        $this->streams->syncForReplay($display, $replayed, $duration);
        $this->events->record(
            $display->id,
            DisplayEvent::Shown,
            $entry->content_name,
            'Rejeu de l’historique'.($duration === null ? '' : " — pendant {$duration} s").' — '.DisplayTransition::describe($payload['transition'] ?? null),
            $replayed,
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
