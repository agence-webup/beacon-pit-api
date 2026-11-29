<?php

namespace App\Support;

/**
 * Kind of system behind an authorized sender (colonne `authorized_senders.type`).
 */
final class SenderType
{
    public const Reseller = 'reseller';

    public const Agency = 'agency';

    public const Home = 'home';

    public const Other = 'other';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Reseller => __('Site revendeur'),
            self::Agency => __('Site de l’agence'),
            self::Home => __('Domotique'),
            self::Other => __('Autre'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::labels());
    }
}
