<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Support\Locale;
use App\Support\Preview\PanelPreview;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Keeps each display on its wanted state ({@see DisplayStream}).
 *
 * Queues a freshly rendered frame when the content was edited or its refresh interval
 * elapsed, goes back to the previous content (or clears the panel) when a temporary
 * content ends, and clears the panel when the content is disabled or gone.
 */
final class DisplayStreamRefresher
{
    public function __construct(
        private PanelPreview $preview,
        private DisplayFrameQueue $queue,
        private DynamicDisplayRefresh $refresh,
        private DisplayEventLog $events,
        private PlaylistPlayer $playlists,
        private PlaylistScheduler $schedule,
        private PlaylistAssignments $assignments,
        private DisplayHistoryLog $history,
    ) {}

    /**
     * @return int Number of frames queued, clears included.
     */
    public function refreshDue(?Carbon $at = null): int
    {
        $moment = $at ?? now();
        $queued = 0;

        // A panel showing an alert keeps its wanted state as it is until the alert ends.
        $alerted = Display::query()->whereNotNull('alert_id')->pluck('id');

        foreach (DisplayStream::query()->with('content')->get() as $stream) {
            if ($alerted->contains($stream->display_id)) {
                continue;
            }

            if ($stream->isExpired($moment)) {
                $queued += $this->endTemporary($stream, $moment);

                continue;
            }

            $queued += $this->refresh($stream, $moment);
        }

        return $queued + $this->schedule->tick($moment);
    }

    /**
     * The last alert ended: put the panel back on its wanted state, with the default fade.
     *
     * @return int Number of frames queued.
     */
    public function restoreAfterAlert(int $displayId, ?Carbon $at = null): int
    {
        $moment = $at ?? now();
        $stream = DisplayStream::query()->with('content')->where('display_id', $displayId)->first();

        if ($stream === null) {
            $this->queue->clear($displayId);

            return 1;
        }

        if ($stream->isExpired($moment)) {
            return $this->endTemporary($stream, $moment);
        }

        if ($stream->display_history_id !== null) {
            return $this->refreshReplay($stream, $moment, force: true, transition: DisplayTransition::defaultFor($displayId));
        }

        $stream->forceFill(['needs_refresh' => true, 'last_refreshed_at' => null])->save();

        return $this->refresh($stream, $moment, force: true, transition: DisplayTransition::defaultFor($displayId));
    }

    /**
     * Queue the current state again, for a panel that just (re)connected.
     */
    public function resend(int $displayId, ?Carbon $at = null): int
    {
        $stream = DisplayStream::query()->with('content')->where('display_id', $displayId)->first();

        if ($stream === null) {
            return 0;
        }

        $moment = $at ?? now();

        if ($stream->isExpired($moment)) {
            return $this->endTemporary($stream, $moment);
        }

        // A frame already waiting is the latest state: the panel receives it right away.
        if (! $stream->needs_refresh && $this->hasPendingFrame($displayId)) {
            return 0;
        }

        $stream->forceFill(['needs_refresh' => true, 'last_refreshed_at' => null])->save();

        return $this->refresh($stream, $moment, force: true);
    }

    /**
     * @param  string|null  $historySource  Set when the content itself changes: the new display is added to the history.
     * @param  array<string, mixed>|null  $transition  Set when the content itself changes (next playlist item, end of a
     *                                                 temporary display); a refresh of the same content comes in at once.
     */
    private function refresh(DisplayStream $stream, Carbon $moment, bool $force = false, ?array $transition = null, ?string $historySource = null): int
    {
        if ($stream->display_history_id !== null) {
            return $this->refreshReplay($stream, $moment, $force);
        }

        $content = $stream->content;

        if ($stream->playlist_id !== null && $this->itemIsOver($stream, $content, $moment)) {
            return $this->advance($stream, $moment);
        }

        if ($content === null || ! $content->enabled) {
            return $this->clearAndForget(
                $stream,
                DisplayEvent::Removed,
                $content?->name,
                $content === null ? 'Contenu supprimé' : 'Contenu désactivé',
            );
        }

        $edited = $stream->needs_refresh;

        if (! $edited && ! $this->intervalElapsed($stream, $moment)) {
            return 0;
        }

        // A frame still waiting for the panel is only replaced when the content changed.
        if (! $edited && $this->hasPendingFrame((int) $stream->display_id)) {
            return 0;
        }

        $payload = $this->payload($stream, $content, $moment, $transition);

        if ($payload === null) {
            return $this->clearAndForget($stream, DisplayEvent::Error, $content->name, 'Rendu impossible');
        }

        // A clock re-rendered every second mostly gives the same picture: it is not queued again (nor stored, nor
        // sent to the panel), the interval just starts over.
        $unchanged = ! $force
            && $this->queue->lastPixels((int) $stream->display_id) === $payload['pixels'];

        if ($edited) {
            $stream->forceFill(['needs_refresh' => false])->save();
        }

        if ($unchanged) {
            if (! $edited) {
                $stream->markRefreshed($moment);
            }

            return 0;
        }

        $this->queue->push((int) $stream->display_id, $payload, replacePending: $edited);

        if ($historySource !== null) {
            $this->history->record((int) $stream->display_id, $payload, $historySource, $content, $stream->playlist);
        }

        return 1;
    }

    /**
     * A replayed image never changes: it is only sent again to a panel that just (re)connected,
     * or after a temporary display that covered it (then with a transition).
     *
     * @param  array<string, mixed>|null  $transition
     */
    private function refreshReplay(DisplayStream $stream, Carbon $moment, bool $force, ?array $transition = null): int
    {
        if (! $force) {
            return 0;
        }

        $entry = $stream->history()->with('snapshot')->first();

        if ($entry === null) {
            return $this->clearAndForget($stream, DisplayEvent::Removed, null, 'Entrée de l’historique supprimée');
        }

        $stream->forceFill(['needs_refresh' => false])->save();
        $this->queue->push(
            (int) $stream->display_id,
            DisplayPayload::fromHistory($entry, $this->payloadDuration($stream, $moment), $transition),
            replacePending: true,
        );

        return 1;
    }

    private function itemIsOver(DisplayStream $stream, ?Content $content, Carbon $moment): bool
    {
        return $content === null
            || ! $content->enabled
            || ($stream->item_ends_at !== null && $moment->gte($stream->item_ends_at));
    }

    /**
     * The current playlist item is over: show the next one, or stop when nothing can be played.
     */
    private function advance(DisplayStream $stream, Carbon $moment): int
    {
        $playlist = $stream->playlist;

        if ($playlist === null || ! $playlist->enabled) {
            return $this->clearAndForget(
                $stream,
                DisplayEvent::Removed,
                $playlist?->name,
                $playlist === null ? 'Playlist supprimée' : 'Playlist désactivée',
            );
        }

        $next = $this->playlists->next($playlist, $stream->playlist_item_id);

        if ($next === null) {
            return $this->clearAndForget($stream, DisplayEvent::Ended, $playlist->name, 'Aucun contenu à jouer dans la playlist');
        }

        // A single playable item keeps showing: no need to send the same frame again.
        if ($next->id === $stream->playlist_item_id && $stream->content_id === $next->content_id) {
            $stream->forceFill(['item_ends_at' => $moment->copy()->addSeconds($next->duration_seconds)])->save();

            return 0;
        }

        $stream->forceFill([
            'content_id' => $next->content_id,
            'playlist_item_id' => $next->id,
            'item_ends_at' => $moment->copy()->addSeconds($next->duration_seconds),
            'refresh_interval_seconds' => $this->refresh->intervalSeconds($next->content),
            'last_refreshed_at' => null,
            'needs_refresh' => true,
        ])->save();
        $stream->setRelation('content', $next->content);

        return $this->refresh($stream, $moment, force: true, transition: DisplayTransition::forItem($next), historySource: $stream->source === DisplayStream::Scheduled ? DisplayHistory::Scheduled : DisplayHistory::Playlist);
    }

    private function intervalElapsed(DisplayStream $stream, Carbon $moment): bool
    {
        if ($stream->refresh_interval_seconds === null || $stream->last_refreshed_at === null) {
            return false;
        }

        return $moment->gte($stream->last_refreshed_at->copy()->addSeconds($stream->refresh_interval_seconds));
    }

    /**
     * A temporary display ended: show what it covered (resuming a playlist), or clear the panel.
     */
    private function endTemporary(DisplayStream $stream, Carbon $moment): int
    {
        $endedName = $stream->content?->name ?? $stream->playlist?->name ?? $stream->history?->content_name;

        if ($stream->previous_history_id !== null) {
            return $this->endTemporaryOverReplay($stream, $moment, $endedName);
        }

        $previous = $stream->previous_content_id === null ? null : Content::query()->find($stream->previous_content_id);
        $previousExpiresAt = $stream->previous_expires_at;
        $playlist = $stream->previous_playlist_id === null ? null : Playlist::query()->find($stream->previous_playlist_id);
        $resumed = $playlist?->enabled ? $this->playlists->itemFor($playlist, $previous?->id) : null;
        $content = $resumed?->content ?? ($previous?->enabled ? $previous : null);

        if ($content === null || ($previousExpiresAt !== null && $moment->gte($previousExpiresAt))) {
            return $this->clearAndForget($stream, DisplayEvent::Ended, $endedName, 'Durée écoulée');
        }

        $stream->forceFill([
            'content_id' => $content->id,
            'display_history_id' => null,
            'playlist_id' => $resumed === null ? null : $playlist->id,
            'playlist_item_id' => $resumed?->id,
            'item_ends_at' => $resumed === null ? null : $moment->copy()->addSeconds($resumed->duration_seconds),
            'previous_content_id' => null,
            'previous_playlist_id' => null,
            'previous_expires_at' => null,
            'duration_seconds' => $previousExpiresAt === null ? null : max(1, (int) $moment->diffInSeconds($previousExpiresAt, true)),
            'refresh_interval_seconds' => $this->refresh->intervalSeconds($content),
            'expires_at' => $previousExpiresAt,
            'last_refreshed_at' => null,
            'needs_refresh' => true,
        ])->save();
        $stream->setRelation('content', $content);
        $this->events->record(
            (int) $stream->display_id,
            DisplayEvent::Restored,
            $resumed === null ? $content->name : $playlist->name,
            $endedName === null ? null : "Fin de « {$endedName} »",
        );

        return $this->refresh($stream, $moment, force: true, transition: DisplayTransition::defaultFor((int) $stream->display_id), historySource: DisplayHistory::Restored);
    }

    /**
     * A temporary display that covered a replay ended: show that replayed image again, or clear the panel.
     */
    private function endTemporaryOverReplay(DisplayStream $stream, Carbon $moment, ?string $endedName): int
    {
        $entry = DisplayHistory::query()->find($stream->previous_history_id);
        $previousExpiresAt = $stream->previous_expires_at;

        if ($entry === null || ($previousExpiresAt !== null && $moment->gte($previousExpiresAt))) {
            return $this->clearAndForget($stream, DisplayEvent::Ended, $endedName, 'Durée écoulée');
        }

        $stream->forceFill([
            'content_id' => null,
            'display_history_id' => $entry->id,
            'playlist_id' => null,
            'playlist_item_id' => null,
            'item_ends_at' => null,
            'previous_content_id' => null,
            'previous_history_id' => null,
            'previous_playlist_id' => null,
            'previous_expires_at' => null,
            'duration_seconds' => $previousExpiresAt === null ? null : max(1, (int) $moment->diffInSeconds($previousExpiresAt, true)),
            'refresh_interval_seconds' => null,
            'expires_at' => $previousExpiresAt,
            'last_refreshed_at' => null,
            'needs_refresh' => false,
        ])->save();
        $this->events->record(
            (int) $stream->display_id,
            DisplayEvent::Restored,
            $entry->content_name,
            $endedName === null ? null : "Fin de « {$endedName} »",
        );

        return $this->refreshReplay($stream, $moment, force: true, transition: DisplayTransition::defaultFor((int) $stream->display_id));
    }

    private function clearAndForget(DisplayStream $stream, string $event, ?string $contentName, ?string $message): int
    {
        $displayId = (int) $stream->display_id;
        $this->events->record($displayId, $event, $contentName, $message);
        $stream->delete();

        // When the schedule takes over right away, blanking the panel first would only make it flash.
        if ($this->assignments->activeFor($displayId) !== null) {
            return 0;
        }

        $this->queue->clear($displayId);

        return 1;
    }

    /**
     * @param  array<string, mixed>|null  $transition
     * @return array<string, mixed>|null
     */
    private function payload(DisplayStream $stream, Content $content, Carbon $moment, ?array $transition = null): ?array
    {
        try {
            // The picture is drawn in the language of the panel that will show it.
            return Locale::using(
                Display::query()->whereKey($stream->display_id)->value('locale'),
                fn (): array => DisplayPayload::fromContent(
                    $content,
                    $this->preview->renderContent($content, $moment),
                    $this->payloadDuration($stream, $moment),
                    transition: $transition,
                ),
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Informational for the node: the time left on a playlist item, else the stream duration.
     */
    private function payloadDuration(DisplayStream $stream, Carbon $moment): int
    {
        if ($stream->playlist_id !== null && $stream->item_ends_at !== null) {
            return max(1, (int) ceil($moment->diffInSeconds($stream->item_ends_at, false)));
        }

        return $stream->duration_seconds ?? DisplayPayload::InfiniteDuration;
    }

    private function hasPendingFrame(int $displayId): bool
    {
        return DisplayFrame::query()
            ->where('display_id', $displayId)
            ->where('status', DisplayFrame::Pending)
            ->exists();
    }
}
