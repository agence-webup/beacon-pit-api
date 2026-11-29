<?php

namespace App\Support;

use App\Models\Alert;

/**
 * Severity of an {@see Alert}, from the least to the most urgent.
 */
final class AlertLevel
{
    public const Info = 'info';

    public const Warning = 'warning';

    public const Critical = 'critical';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Info => __('Information'),
            self::Warning => __('Avertissement'),
            self::Critical => __('Critique'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    /**
     * The color of the alert text and bar on the panel: blue, orange or red.
     */
    public static function panelColor(?string $level): string
    {
        return match ($level) {
            self::Info => '#00B4FF',
            self::Warning => '#FFA500',
            default => '#FF0000',
        };
    }

    public static function color(string $level): string
    {
        return match ($level) {
            self::Critical => 'danger',
            self::Warning => 'warning',
            default => 'info',
        };
    }
}
