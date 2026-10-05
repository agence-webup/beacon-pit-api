<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Settings\Settings;

/**
 * Decides whether a content needs periodic re-rendering on the panel.
 */
final class DynamicDisplayRefresh
{
    public const DatetimeTickSeconds = 1;

    public function intervalSeconds(Content $content): ?int
    {
        $settings = $content->moduleSettings();

        if ($settings === null) {
            return null;
        }

        return match ($settings->module) {
            ContentType::Datetime => $this->datetimeInterval($settings->parameters),
            // The clock keeps ticking; weather values are cached so re-rendering stays cheap.
            'clock-weather' => self::DatetimeTickSeconds,
            ContentType::Weather => $this->weatherInterval(),
            // Orders and home measures change when a sender pushes: look again every few seconds.
            ContentType::Stats, ContentType::Domotics => max(1, (int) Settings::get('live_modules.refresh_seconds')),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function datetimeInterval(array $parameters): ?int
    {
        $display = $parameters['display'] ?? 'both';

        if (! is_string($display)) {
            return null;
        }

        return match ($display) {
            'time', 'both' => self::DatetimeTickSeconds,
            default => null,
        };
    }

    /**
     * Matches the OpenWeather cache so each refresh brings new data without extra HTTP calls.
     */
    private function weatherInterval(): int
    {
        return max(1, (int) config('services.openweather.cache_seconds', 600));
    }
}
