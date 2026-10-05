<?php

namespace App\Support\Display;

use App\Models\PlaylistItem;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;

/**
 * The optional `transition` of a display or clear message: how the node animates from the image
 * on the panel to the new one. The node does the animation, Laravel only decides which one.
 *
 * Without it the node replaces the image at once, which is what a refresh of the same content
 * (clock, weather, an edit) and an alert want.
 */
final class DisplayTransition
{
    /** The transition used when the fixed display changes, so the panel never switches abruptly. */
    public const DefaultDurationMs = 400;

    /** Duration of a playlist transition with no speed set. */
    public const ItemDurationMs = 500;

    public const MinDurationMs = 150;

    public const MaxDurationMs = 2000;

    /**
     * @return array{type: string, duration_ms: int}
     */
    public static function default(): array
    {
        return ['type' => 'fade', 'duration_ms' => self::DefaultDurationMs];
    }

    /**
     * The transition of a playlist item, or null when it is static.
     *
     * The speed is a rate: speed 2 plays twice as fast as speed 1 (1000 ms). A fade ignores the direction.
     *
     * @return array{type: string, duration_ms: int, direction?: string}|null
     */
    public static function forItem(PlaylistItem $item): ?array
    {
        $duration = $item->speed === null
            ? self::ItemDurationMs
            : max(self::MinDurationMs, min(self::MaxDurationMs, intdiv(1000, max(1, $item->speed))));

        return match ($item->display_mode) {
            PlaylistDisplayMode::Fade => ['type' => 'fade', 'duration_ms' => $duration],
            PlaylistDisplayMode::Slide => [
                'type' => 'slide',
                'direction' => $item->direction ?? PlaylistDirection::Left,
                'duration_ms' => $duration,
            ],
            default => null,
        };
    }

    /**
     * The transition of an item, or the default fade when the item is static: used when a playlist starts,
     * which is a change of the fixed display.
     *
     * @return array{type: string, duration_ms: int, direction?: string}
     */
    public static function forPlaylistStart(PlaylistItem $item): array
    {
        return self::forItem($item) ?? self::default();
    }
}
