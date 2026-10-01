<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayPlaylist;
use App\Models\DisplayStream;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Starts and stops the playlists assigned to a display ({@see DisplayPlaylist}).
 *
 * {@see PlaylistAssignments} picks the assignment that applies. Anything sent by hand
 * wins over the schedule: it is left alone until it ends.
 */
final class PlaylistScheduler
{
    public function __construct(
        private PlaylistAssignments $assignments,
        private DisplayBroadcaster $broadcaster,
        private DisplayFrameQueue $queue,
        private DisplayEventLog $events,
    ) {}

    /**
     * @return int Number of frames queued, clears included.
     */
    public function tick(?Carbon $at = null): int
    {
        $moment = $at ?? now();
        $queued = 0;

        $displays = Display::query()
            ->where('enabled', true)
            ->where(function ($query): void {
                $query->whereHas('displayPlaylists', fn ($assignments) => $assignments->where('enabled', true))
                    ->orWhereHas('stream', fn ($streams) => $streams->where('source', DisplayStream::Scheduled));
            })
            ->with('stream')
            ->get();

        foreach ($displays as $display) {
            $queued += $this->sync($display, $moment);
        }

        return $queued;
    }

    private function sync(Display $display, Carbon $moment): int
    {
        $stream = $display->stream;

        if ($stream !== null && $stream->source === DisplayStream::Manual) {
            return 0;
        }

        $active = $this->assignments->activeFor($display, $moment);

        if ($stream !== null && $active !== null && $stream->display_playlist_id === $active->id) {
            return 0;
        }

        if ($active !== null) {
            try {
                $this->broadcaster->showPlaylist($display, $active->playlist, assignment: $active);
            } catch (DisplayBroadcastException $exception) {
                Log::warning('Scheduled playlist could not start', [
                    'display_id' => $display->id,
                    'playlist_id' => $active->playlist_id,
                    'message' => $exception->getMessage(),
                ]);

                return 0;
            }

            return 1;
        }

        if ($stream === null) {
            return 0;
        }

        $this->queue->clear($display->id);
        $this->events->record($display->id, DisplayEvent::Ended, $stream->playlist?->name, 'Plage de diffusion terminée');
        $stream->delete();

        return 1;
    }
}
