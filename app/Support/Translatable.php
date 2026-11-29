<?php

namespace App\Support;

/**
 * A text an author writes once per language. It is stored as a plain string while only the default language is
 * written (what every content did before), and as `['fr' => '…', 'en' => '…']` as soon as another one is.
 */
final class Translatable
{
    /**
     * The text in the given language (the current one by default): its own translation, else the default
     * language's, else the first one written.
     */
    public static function resolve(mixed $value, ?string $locale = null): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (! is_array($value)) {
            return '';
        }

        $texts = self::texts($value);

        return $texts[Locale::resolve($locale ?? app()->getLocale())]
            ?? $texts[Locale::default()]
            ?? (array_values($texts)[0] ?? '');
    }

    /**
     * The text to store: blanks dropped, a plain string when only the default language is left.
     *
     * @return string|array<string, string>
     */
    public static function normalize(mixed $value): string|array
    {
        if (is_string($value)) {
            return $value;
        }

        $texts = self::texts(is_array($value) ? $value : []);

        if (array_keys($texts) === [Locale::default()]) {
            return $texts[Locale::default()];
        }

        return $texts;
    }

    /**
     * The shape the language tabs of the form work on: one entry per language written.
     *
     * @return array<string, string>
     */
    public static function forForm(mixed $value): array
    {
        return is_string($value) ? [Locale::default() => $value] : self::texts(is_array($value) ? $value : []);
    }

    /**
     * @param  array<mixed>  $value
     * @return array<string, string> The non-blank texts of the languages that are offered.
     */
    private static function texts(array $value): array
    {
        $texts = [];

        foreach (Locale::all() as $locale) {
            if (is_string($value[$locale] ?? null) && trim($value[$locale]) !== '') {
                $texts[$locale] = $value[$locale];
            }
        }

        return $texts;
    }
}
