<?php

namespace App\Support\Preview\Sources;

use App\Services\Weather\OpenWeatherCurrent;
use App\Services\Weather\OpenWeatherService;
use App\Support\Preview\Contracts\PreviewSource;

/**
 * Preview sources backed by OpenWeather current weather (cached in the service).
 */
final class OpenWeatherPreviewSources
{
    public function __construct(private OpenWeatherService $weather) {}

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
        ];
    }

    /**
     * @param  callable(OpenWeatherCurrent): string  $formatValue
     */
    private function source(string $key, string $fallback, callable $formatValue): OpenWeatherPreviewSource
    {
        return new OpenWeatherPreviewSource($key, $this->weather, $fallback, $formatValue(...));
    }
}
