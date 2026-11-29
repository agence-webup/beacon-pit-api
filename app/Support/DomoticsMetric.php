<?php

namespace App\Support;

/**
 * What a sender can report with POST /api/domotics. Consumption has its own endpoint ({@see ConsumptionKind}).
 */
final class DomoticsMetric
{
    public const Temperature = 'temperature';

    public const Humidity = 'humidity';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Temperature => __('Température (°C)'),
            self::Humidity => __('Humidité (%)'),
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
