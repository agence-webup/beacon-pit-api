<?php

namespace App\Support;

use App\Models\AuthorizedSender;

/**
 * What an authorized sender is allowed to push (stored in {@see AuthorizedSender::$abilities}).
 */
final class SenderAbility
{
    public const Orders = 'orders';

    public const Alerts = 'alerts';

    public const Consumption = 'consumption';

    public const Domotics = 'domotics';

    public const PixelArt = 'pixel-art';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Orders => 'Commandes',
            self::Alerts => 'Alertes',
            self::Consumption => 'Consommation',
            self::Domotics => 'Domotique',
            self::PixelArt => 'Pixel art',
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
