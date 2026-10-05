<?php

namespace App\Support\Display;

use App\Models\Composition;
use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Modules\ModuleRegistry;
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

        return $this->forModule($settings->module, $settings->parameters);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function forModule(string $module, array $parameters): ?int
    {
        return match ($module) {
            ContentType::Datetime => $this->datetimeInterval($parameters),
            // The clock keeps ticking; weather values are cached so re-rendering stays cheap.
            'clock-weather' => self::DatetimeTickSeconds,
            ContentType::Weather => $this->weatherInterval(),
            // Orders and home measures change when a sender pushes: look again every few seconds.
            ContentType::Stats, ContentType::Domotics => max(1, (int) Settings::get('live_modules.refresh_seconds')),
            CompositionModuleDefinition::Key => $this->compositionInterval($parameters),
            default => null,
        };
    }

    /**
     * A composition refreshes as often as its liveliest module.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function compositionInterval(array $parameters): ?int
    {
        $id = $parameters['composition_id'] ?? null;
        $composition = is_numeric($id) ? Composition::find((int) $id) : null;
        $modules = app(ModuleRegistry::class);
        $intervals = [];

        foreach ($composition->widgets ?? [] as $widget) {
            $module = $widget['module'] ?? null;

            if (($widget['kind'] ?? null) !== 'module' || ! is_string($module) || ! $modules->has($module) || $module === CompositionModuleDefinition::Key) {
                continue;
            }

            $interval = $this->forModule($module, $modules->defaultParametersFor($module));

            if ($interval !== null) {
                $intervals[] = $interval;
            }
        }

        return $intervals === [] ? null : min($intervals);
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
