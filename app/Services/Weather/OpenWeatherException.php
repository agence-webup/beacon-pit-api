<?php

namespace App\Services\Weather;

use RuntimeException;
use Throwable;

final class OpenWeatherException extends RuntimeException
{
    public static function missingApiKey(): self
    {
        return new self('OpenWeather API key is not configured.');
    }

    public static function apiError(int $status, string $message): self
    {
        return new self("OpenWeather request failed with status {$status}: {$message}");
    }

    public static function invalidResponse(string $reason): self
    {
        return new self("OpenWeather response is invalid: {$reason}");
    }

    public static function connectionFailed(Throwable $previous): self
    {
        return new self('OpenWeather request could not be completed.', 0, $previous);
    }
}
