<?php

namespace App\Support;

/**
 * How a consumption value must be read.
 *
 * Instant: a rate measured at that moment (watts, litres per minute), the total is the area under the samples.
 * Index: a meter that only grows (kWh, m3), the total is the sum of its increases.
 */
final class ConsumptionMetric
{
    public const Instant = 'instant';

    public const Index = 'index';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Instant => __('Instantané (puissance, débit)'),
            self::Index => __('Index de compteur (cumul)'),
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
