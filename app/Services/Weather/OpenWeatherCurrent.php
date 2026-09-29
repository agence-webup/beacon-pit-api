<?php

namespace App\Services\Weather;

/**
 * Normalized snapshot of OpenWeather current weather (metric units).
 */
final readonly class OpenWeatherCurrent
{
    public function __construct(
        public string $city,
        public float $temperatureCelsius,
        public int $humidity,
        public string $conditions,
        public float $windSpeedMetersPerSecond,
    ) {}
}
