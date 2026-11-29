<?php

namespace App\Support;

use App\Models\ConsumptionReading;

/**
 * What a {@see ConsumptionReading} measures, with the unit assumed when the sender gives none.
 */
final class ConsumptionKind
{
    public const Electricity = 'electricity';

    public const Water = 'water';

    public const Gas = 'gas';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Electricity => __('Électricité'),
            self::Water => __('Eau'),
            self::Gas => __('Gaz'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    public static function defaultUnit(string $kind): string
    {
        return match ($kind) {
            self::Water, self::Gas => 'm3',
            default => 'kWh',
        };
    }
}
