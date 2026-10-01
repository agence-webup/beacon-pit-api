<?php

namespace App\Support;

/**
 * Types fonctionnels de contenu (colonne {@see Content::$content_type}).
 *
 * Ajouter une constante et une entrée dans {@see labels()} pour étendre la liste.
 */
final class ContentType
{
    public const Weather = 'weather';

    public const Datetime = 'datetime';

    public const Drawing = 'drawing';

    public const Event = 'event';

    public const Stats = 'stats';

    public const Domotics = 'domotics';

    public const Alert = 'alert';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::Weather,
            self::Datetime,
            self::Drawing,
            self::Event,
            self::Stats,
            self::Domotics,
            self::Alert,
        ];
    }

    /**
     * Types whose data will be pushed to this app by external modules (home automation, orders, calendar).
     *
     * Their code is kept, but they are neither offered nor fed with sample data until the sources are
     * connected. Remove a type from this list to bring it back.
     *
     * @return list<string>
     */
    public static function awaitingExternalData(): array
    {
        return [
            self::Event,
            self::Stats,
            self::Domotics,
        ];
    }

    public static function isAwaitingExternalData(string $type): bool
    {
        return in_array($type, self::awaitingExternalData(), true);
    }

    /**
     * Types that can be picked today.
     *
     * @return array<string, string>
     */
    public static function selectableLabels(): array
    {
        return array_diff_key(self::labels(), array_flip(self::awaitingExternalData()));
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Weather => 'Météo',
            self::Datetime => 'Date / heure',
            self::Drawing => 'Dessin',
            self::Event => 'Événement',
            self::Stats => 'Statistiques',
            self::Domotics => 'Domotique',
            self::Alert => 'Alerte',
        ];
    }

    public static function label(string $type): string
    {
        return self::labels()[$type] ?? $type;
    }
}
