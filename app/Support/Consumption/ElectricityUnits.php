<?php

namespace App\Support\Consumption;

/**
 * Converts the units a sender may use for electricity into kW and kWh. An unknown unit gives null:
 * it is left out rather than guessed.
 */
final class ElectricityUnits
{
    /**
     * A power (or a meter rate, kWh/h) in kW.
     */
    public static function toKw(?float $value, ?string $unit): ?float
    {
        return $value === null ? null : match (self::normalize($unit)) {
            'w', 'wh/h' => $value / 1000,
            'kw', 'kwh/h' => $value,
            default => null,
        };
    }

    /**
     * An energy (a meter in kWh, or watts integrated over hours) in kWh.
     */
    public static function toKwh(?float $value, ?string $unit): ?float
    {
        return $value === null ? null : match (self::normalize($unit)) {
            'wh', 'w·h' => $value / 1000,
            'kwh', 'kw·h' => $value,
            default => null,
        };
    }

    private static function normalize(?string $unit): string
    {
        return strtolower(trim((string) $unit));
    }
}
