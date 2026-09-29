<?php

namespace App\Support\Preview\Sources;

use App\Services\Weather\OpenWeatherCurrent;
use App\Services\Weather\OpenWeatherService;
use App\Support\Preview\Contracts\PreviewSource;
use App\Support\Preview\PreviewWeatherContext;

/**
 * Preview sources backed by OpenWeather current weather (cached in the service).
 */
final class OpenWeatherPreviewSources
{
    public function __construct(
        private OpenWeatherService $weather,
        private PreviewWeatherContext $context,
    ) {}

    /**
     * @return list<PreviewSource>
     */
    public function sources(): array
    {
        return [
            $this->source(
                'weather.temperature',
                '18',
                fn (OpenWeatherCurrent $current): string => (string) (int) round($current->temperatureCelsius),
            ),
            $this->source(
                'weather.conditions',
                'NUAGEUX',
                fn (OpenWeatherCurrent $current): string => $current->conditions,
            ),
            $this->source(
                'weather.humidity',
                '64',
                fn (OpenWeatherCurrent $current): string => (string) $current->humidity,
            ),
            $this->source(
                'weather.wind',
                '12',
                fn (OpenWeatherCurrent $current): string => (string) (int) round($current->windSpeedMetersPerSecond * 3.6),
            ),
            $this->source(
                'weather.uv',
                '3',
                fn (OpenWeatherCurrent $current): string => $current->uvIndex !== null
                    ? (string) (int) round($current->uvIndex)
                    : '3',
            ),
        ];
    }

    /**
     * @param  callable(OpenWeatherCurrent): string  $formatValue
     */
    private function source(string $key, string $fallback, callable $formatValue): OpenWeatherPreviewSource
    {
        return new OpenWeatherPreviewSource($key, $this->weather, $this->context, $fallback, $formatValue(...));
    }
}
