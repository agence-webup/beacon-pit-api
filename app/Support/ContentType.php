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
