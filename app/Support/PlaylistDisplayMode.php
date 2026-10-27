<?php

namespace App\Support;

final class PlaylistDisplayMode
{
    public const Static = 'static';

    public const Fade = 'fade';

    public const Slide = 'slide';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::Static,
            self::Fade,
            self::Slide,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Static => __('Statique'),
            self::Fade => __('Fondu'),
            self::Slide => __('Glissement'),
        ];
    }

    public static function label(string $mode): string
    {
        return self::labels()[$mode] ?? $mode;
    }
}
