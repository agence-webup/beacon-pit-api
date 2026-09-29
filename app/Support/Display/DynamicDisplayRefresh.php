<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Support\ContentType;

/**
 * Decides whether a content needs periodic re-rendering on the panel.
 */
final class DynamicDisplayRefresh
{
    public const DatetimeTickSeconds = 1;

    public function intervalSeconds(Content $content): ?int
    {
        $settings = $content->moduleSettings();

        if ($settings === null || $settings->module !== ContentType::Datetime) {
            return null;
        }

        $display = $settings->parameters['display'] ?? 'both';

        if (! is_string($display)) {
            return null;
        }

        return match ($display) {
            'time', 'both' => self::DatetimeTickSeconds,
            default => null,
        };
    }
}
