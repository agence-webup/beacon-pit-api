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
            self::Info => 'Information',
            self::Warning => 'Avertissement',
            self::Critical => 'Critique',
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::labels());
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
