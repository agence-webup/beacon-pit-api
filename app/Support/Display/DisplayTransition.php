<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\PlaylistItem;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use App\Support\Settings\Settings;

/**
 * The optional `transition` of a display or clear message: how the node animates from the image
 * on the panel to the new one. The node does the animation, Laravel only decides which one.
 *
 * Without it the node replaces the image at once, which is what a refresh of the same content
 * (clock, weather, an edit) and an alert want.
 */
final class DisplayTransition
{
    /** Duration of a playlist transition with no speed set. */
    public const ItemDurationMs = 500;

    public const MinDurationMs = 150;

    public const MaxDurationMs = 2000;

    /**
     * The system default (Configuration page), or null when it is "none": the image is replaced at once.
     *
     * @return array{type: string, duration_ms: int, direction?: string}|null
     */
    public static function default(): ?array
    {
        return self::build(
            (string) Settings::get('transition.type'),
            (string) Settings::get('transition.direction'),
            (int) Settings::get('transition.duration_ms'),
        );
    }

    /**
     * The default transition of one display: its own choice, else the system default.
     *
     * @return array{type: string, duration_ms: int, direction?: string}|null
     */
    public static function defaultFor(Display|int|null $display): ?array
    {
        $display = is_int($display)
            ? Display::query()->find($display, ['id', 'transition_type', 'transition_direction', 'transition_duration_ms'])
            : $display;

        if ($display === null || $display->transition_type === null) {
            return self::default();
        }

        return self::build(
            $display->transition_type,
            $display->transition_direction ?? (string) Settings::get('transition.direction'),
            $display->transition_duration_ms ?? (int) Settings::get('transition.duration_ms'),
        );
    }

    /**
     * A transition in words, for the journal: « fondu 400 ms », « glissement vers le haut 500 ms », « sans transition ».
     *
     * @param  array{type: string, duration_ms: int, direction?: string}|null  $transition
     */
    public static function describe(?array $transition): string
    {
        return match ($transition['type'] ?? null) {
            'fade' => "fondu {$transition['duration_ms']} ms",
            'slide' => 'glissement vers '.mb_strtolower(PlaylistDirection::label($transition['direction'] ?? null))." {$transition['duration_ms']} ms",
            default => 'sans transition',
        };
    }

    /**
     * @return array{type: string, duration_ms: int, direction?: string}|null
     */
    private static function build(string $type, string $direction, int $durationMs): ?array
    {
        return match ($type) {
            'slide' => ['type' => 'slide', 'direction' => $direction, 'duration_ms' => $durationMs],
            'fade' => ['type' => 'fade', 'duration_ms' => $durationMs],
            default => null,
        };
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
     * @return array{type: string, duration_ms: int, direction?: string}|null
     */
    public static function forPlaylistStart(PlaylistItem $item, Display|int|null $display = null): ?array
    {
        return self::forItem($item) ?? self::defaultFor($display);
    }
}
