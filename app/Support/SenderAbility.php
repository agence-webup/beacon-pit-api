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
            self::Orders => __('Commandes'),
            self::Alerts => __('Alertes'),
            self::Consumption => __('Consommation'),
            self::Domotics => __('Domotique'),
            self::PixelArt => __('Pixel art'),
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
