<?php

namespace App\Support\Display;

use App\Models\Playlist;
use App\Models\PlaylistItem;
use Illuminate\Support\Collection;

/**
 * Chooses which playlist item comes next. Items play in order and loop.
 *
 * Disabled items, and items whose content is disabled or gone, are skipped.
 * The transition into an item is chosen by {@see DisplayTransition::forItem()} and played by the node.
 */
final class PlaylistPlayer
{
    /**
     * @return Collection<int, PlaylistItem>
     */
    public function playableItems(Playlist $playlist): Collection
    {
        return $playlist->items()
            ->where('enabled', true)
            ->whereHas('content', fn ($query) => $query->where('enabled', true))
            ->with('content')
            ->get()
            ->values();
    }

    public function first(Playlist $playlist): ?PlaylistItem
    {
        return $this->playableItems($playlist)->first();
    }

    /**
     * The item after the current one, wrapping around. Starts over when the current item is gone.
     */
    public function next(Playlist $playlist, ?int $currentItemId): ?PlaylistItem
    {
        $items = $this->playableItems($playlist);

        if ($items->isEmpty()) {
            return null;
        }

        $index = $items->search(fn (PlaylistItem $item): bool => $item->id === $currentItemId);

        if ($index === false) {
            return $items->first();
        }

        return $items[($index + 1) % $items->count()];
    }

    /**
     * The item showing a given content, to resume a playlist where it was interrupted.
     */
    public function itemFor(Playlist $playlist, ?int $contentId): ?PlaylistItem
    {
        $items = $this->playableItems($playlist);

        return $items->firstWhere('content_id', $contentId) ?? $items->first();
    }
}
