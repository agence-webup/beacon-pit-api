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
            self::Reseller => 'Site revendeur',
            self::Agency => 'Site de l’agence',
            self::Home => 'Domotique',
            self::Other => 'Autre',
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
