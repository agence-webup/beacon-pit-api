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
        public ?float $uvIndex = null,
    ) {}

    /**
     * @return array{
     *     city: string,
     *     temperature_celsius: float,
     *     humidity: int,
     *     conditions: string,
     *     wind_speed_meters_per_second: float,
     *     uv_index: float|null,
     * }
     */
    public function toCache(): array
    {
        return [
            'city' => $this->city,
            'temperature_celsius' => $this->temperatureCelsius,
            'humidity' => $this->humidity,
            'conditions' => $this->conditions,
            'wind_speed_meters_per_second' => $this->windSpeedMetersPerSecond,
            'uv_index' => $this->uvIndex,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromCache(array $payload): self
    {
        return new self(
            city: (string) ($payload['city'] ?? ''),
            temperatureCelsius: (float) ($payload['temperature_celsius'] ?? 0),
            humidity: (int) ($payload['humidity'] ?? 0),
            conditions: (string) ($payload['conditions'] ?? ''),
            windSpeedMetersPerSecond: (float) ($payload['wind_speed_meters_per_second'] ?? 0),
            uvIndex: isset($payload['uv_index']) && is_numeric($payload['uv_index'])
                ? (float) $payload['uv_index']
                : null,
        );
    }
}
