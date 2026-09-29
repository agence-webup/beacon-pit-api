<?php

namespace App\Services\Weather;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Fetches current weather from OpenWeather and caches the result.
 */
final class OpenWeatherService
{
    private const Endpoint = 'https://api.openweathermap.org/data/2.5/weather';

    public function current(?string $city = null): OpenWeatherCurrent
    {
        $city = $this->resolveCity($city);
        $cacheSeconds = max(1, (int) config('services.openweather.cache_seconds', 600));

        return Cache::remember(
            $this->cacheKey($city),
            $cacheSeconds,
            fn (): OpenWeatherCurrent => $this->fetch($city),
        );
    }

    private function fetch(string $city): OpenWeatherCurrent
    {
        $apiKey = config('services.openweather.key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw OpenWeatherException::missingApiKey();
        }

        try {
            $response = Http::timeout($this->timeoutSeconds())
                ->acceptJson()
                ->get(self::Endpoint, [
                    'q' => $city,
                    'appid' => $apiKey,
                    'units' => 'metric',
                ]);
        } catch (ConnectionException $exception) {
            $this->logFailure($city, 'connection', $exception->getMessage());

            throw OpenWeatherException::connectionFailed($exception);
        }

        if ($response->failed()) {
            $message = is_string($response->json('message'))
                ? $response->json('message')
                : $response->reason();

            $this->logFailure($city, (string) $response->status(), $message);

            throw OpenWeatherException::apiError($response->status(), $message);
        }

        try {
            return $this->mapResponse($response->json(), $city);
        } catch (OpenWeatherException $exception) {
            $this->logFailure($city, 'invalid_response', $exception->getMessage());

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function mapResponse(?array $payload, string $requestedCity): OpenWeatherCurrent
    {
        if ($payload === null) {
            throw OpenWeatherException::invalidResponse('empty JSON body');
        }

        $main = $payload['main'] ?? null;
        $weather = $payload['weather'][0] ?? null;

        if (! is_array($main) || ! is_array($weather)) {
            throw OpenWeatherException::invalidResponse('missing main or weather block');
        }

        $temperature = $main['temp'] ?? null;
        $humidity = $main['humidity'] ?? null;
        $conditions = $weather['main'] ?? $weather['description'] ?? null;
        $wind = $payload['wind']['speed'] ?? 0;
        $city = $payload['name'] ?? $requestedCity;

        if (! is_numeric($temperature) || ! is_numeric($humidity) || ! is_string($conditions) || $conditions === '') {
            throw OpenWeatherException::invalidResponse('missing temperature, humidity, or conditions');
        }

        if (! is_string($city) || $city === '') {
            $city = $requestedCity;
        }

        return new OpenWeatherCurrent(
            city: $city,
            temperatureCelsius: (float) $temperature,
            humidity: (int) $humidity,
            conditions: Str::upper($conditions),
            windSpeedMetersPerSecond: is_numeric($wind) ? (float) $wind : 0.0,
        );
    }

    private function resolveCity(?string $city): string
    {
        $resolved = $city ?? config('services.openweather.city');

        if (! is_string($resolved) || trim($resolved) === '') {
            throw OpenWeatherException::invalidResponse('city is not configured');
        }

        return trim($resolved);
    }

    private function cacheKey(string $city): string
    {
        return 'openweather:current:'.sha1(Str::lower($city));
    }

    private function timeoutSeconds(): int
    {
        $timeout = (int) config('services.openweather.timeout_seconds', 10);

        return max(1, $timeout);
    }

    private function logFailure(string $city, string $reason, string $message): void
    {
        Log::warning('OpenWeather current weather request failed', [
            'city' => $city,
            'reason' => $reason,
            'message' => $message,
        ]);
    }
}
