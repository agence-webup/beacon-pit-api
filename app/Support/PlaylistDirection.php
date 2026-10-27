<?php

namespace App\Support;

final class PlaylistDirection
{
    public const Left = 'left';

    public const Right = 'right';

    public const Up = 'up';

    public const Down = 'down';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::Left,
            self::Right,
            self::Up,
            self::Down,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Left => __('Gauche'),
            self::Right => __('Droite'),
            self::Up => __('Haut'),
            self::Down => __('Bas'),
        ];
    }

    public static function label(?string $direction): string
    {
        if ($direction === null) {
            return '—';
        }

        return self::labels()[$direction] ?? $direction;
    }
}
