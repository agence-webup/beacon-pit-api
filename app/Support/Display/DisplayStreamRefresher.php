<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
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
    ) {}

    /**
     * @return int Number of frames queued, clears included.
     */
    public function refreshDue(?Carbon $at = null): int
    {
        $moment = $at ?? now();
        $queued = 0;

        foreach (DisplayStream::query()->with('content')->get() as $stream) {
            if ($stream->isExpired($moment)) {
                $queued += $this->endTemporary($stream, $moment);

                continue;
            }

            $queued += $this->refresh($stream, $moment);
        }

        return $queued;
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

    private function refresh(DisplayStream $stream, Carbon $moment, bool $force = false): int
    {
        $content = $stream->content;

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

        $payload = $this->payload($stream, $content, $moment);

        if ($payload === null) {
            return $this->clearAndForget($stream, DisplayEvent::Error, $content->name, 'Rendu impossible');
        }

        $unchanged = $edited
            && ! $force
            && $this->queue->lastPixels((int) $stream->display_id) === $payload['pixels'];

        if ($edited) {
            $stream->forceFill(['needs_refresh' => false])->save();
        }

        if ($unchanged) {
            return 0;
        }

        $this->queue->push((int) $stream->display_id, $payload, replacePending: $edited);

        return 1;
    }

    private function intervalElapsed(DisplayStream $stream, Carbon $moment): bool
    {
        if ($stream->refresh_interval_seconds === null || $stream->last_refreshed_at === null) {
            return false;
        }

        return $moment->gte($stream->last_refreshed_at->copy()->addSeconds($stream->refresh_interval_seconds));
    }

    /**
     * A temporary content ended: show what it covered, or clear the panel.
     */
    private function endTemporary(DisplayStream $stream, Carbon $moment): int
    {
        $ended = $stream->content;
        $previous = $stream->previous_content_id === null ? null : Content::query()->find($stream->previous_content_id);
        $previousExpiresAt = $stream->previous_expires_at;

        if ($previous === null
            || ! $previous->enabled
            || ($previousExpiresAt !== null && $moment->gte($previousExpiresAt))) {
            return $this->clearAndForget($stream, DisplayEvent::Ended, $ended?->name, 'Durée écoulée');
        }

        $stream->forceFill([
            'content_id' => $previous->id,
            'previous_content_id' => null,
            'previous_expires_at' => null,
            'duration_seconds' => $previousExpiresAt === null ? null : max(1, (int) $moment->diffInSeconds($previousExpiresAt, true)),
            'refresh_interval_seconds' => $this->refresh->intervalSeconds($previous),
            'expires_at' => $previousExpiresAt,
            'last_refreshed_at' => null,
            'needs_refresh' => true,
        ])->save();
        $stream->setRelation('content', $previous);
        $this->events->record((int) $stream->display_id, DisplayEvent::Restored, $previous->name, $ended === null ? null : "Fin de « {$ended->name} »");

        return $this->refresh($stream, $moment, force: true);
    }

    private function clearAndForget(DisplayStream $stream, string $event, ?string $contentName, ?string $message): int
    {
        $this->queue->clear((int) $stream->display_id);
        $this->events->record((int) $stream->display_id, $event, $contentName, $message);
        $stream->delete();

        return 1;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payload(DisplayStream $stream, Content $content, Carbon $moment): ?array
    {
        try {
            return DisplayPayload::fromContent(
                $content,
                $this->preview->renderContent($content, $moment),
                $stream->duration_seconds ?? DisplayPayload::InfiniteDuration,
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function hasPendingFrame(int $displayId): bool
    {
        return DisplayFrame::query()
            ->where('display_id', $displayId)
            ->where('status', DisplayFrame::Pending)
            ->exists();
    }
}
