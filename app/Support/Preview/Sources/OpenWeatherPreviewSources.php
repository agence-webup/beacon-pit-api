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
                fn (OpenWeatherCurrent $current): string => (string) (int) round($current->temperatureCelsius),
            ),
            $this->source(
                'weather.conditions',
                fn (OpenWeatherCurrent $current): string => $current->conditions,
            ),
            $this->source(
                'weather.humidity',
                fn (OpenWeatherCurrent $current): string => (string) $current->humidity,
            ),
            $this->source(
                'weather.wind',
                fn (OpenWeatherCurrent $current): string => (string) (int) round($current->windSpeedMetersPerSecond * 3.6),
            ),
            $this->source(
                'weather.uv',
                fn (OpenWeatherCurrent $current): string => $current->uvIndex !== null
                    ? (string) (int) round($current->uvIndex)
                    : OpenWeatherPreviewSource::Unavailable,
            ),
        ];
    }

    /**
     * @param  callable(OpenWeatherCurrent): string  $formatValue
     */
    private function source(string $key, callable $formatValue): OpenWeatherPreviewSource
    {
        return new OpenWeatherPreviewSource($key, $this->weather, $this->context, $formatValue(...));
    }
}
