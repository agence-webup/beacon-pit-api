<?php

namespace App\Support;

/**
 * The languages the admin and the panels can speak. French is the default and the language everything falls back to
 * when a translation is missing.
 */
final class Locale
{
    public const French = 'fr';

    public const English = 'en';

    public const Spanish = 'es';

    public const German = 'de';

    public const Italian = 'it';

    /**
     * Each language in its own name, as a person looking for it would recognise it.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::French => 'Français',
            self::English => 'English',
            self::Spanish => 'Español',
            self::German => 'Deutsch',
            self::Italian => 'Italiano',
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    public static function default(): string
    {
        return self::French;
    }

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && in_array($locale, self::all(), true);
    }

    /**
     * The given language when it is supported, the default one otherwise (not chosen yet, or no longer offered).
     */
    public static function resolve(?string $locale): string
    {
        return self::isSupported($locale) ? $locale : self::default();
    }

    /**
     * A date format written with slashes (`d/m/Y H:i`) in the way the language writes dates: German uses dots.
     */
    public static function localizeDate(string $format, ?string $locale = null): string
    {
        $locale = self::resolve($locale ?? app()->getLocale());

        return $locale === self::German ? str_replace('/', '.', $format) : $format;
    }

    /**
     * Runs the callback with the application speaking the given language, then puts the previous one back (the
     * WebSocket server and the scheduler live for days: a language left behind would leak into the next job).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function using(?string $locale, callable $callback): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale(self::resolve($locale));

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }
}
