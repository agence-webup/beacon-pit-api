<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayPlaylist;
use Illuminate\Support\Carbon;

/**
 * Which playlist assignment applies to a display at a given moment.
 *
 * Among the assignments valid right now, the highest priority wins; on a tie the most
 * recent assignment does. A playlist that cannot play anything is not a candidate.
 */
final class PlaylistAssignments
{
    public function __construct(private PlaylistPlayer $playlists) {}

    public function activeFor(Display|int $display, ?Carbon $at = null): ?DisplayPlaylist
    {
        $moment = $at ?? now();
        $displayId = $display instanceof Display ? $display->id : $display;

        return DisplayPlaylist::query()
            ->where('display_id', $displayId)
            ->where('enabled', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $moment))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $moment))
            ->whereHas('playlist', fn ($query) => $query->where('enabled', true))
            ->with('playlist')
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get()
            ->first(fn (DisplayPlaylist $assignment): bool => $this->playlists->first($assignment->playlist) !== null);
    }
}
