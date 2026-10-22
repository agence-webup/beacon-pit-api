<?php

namespace App\Support\Preview\Sources;

use App\Services\Weather\OpenWeatherCurrent;
use App\Services\Weather\OpenWeatherException;
use App\Services\Weather\OpenWeatherService;
use App\Support\Preview\Contracts\PreviewSource;
use App\Support\Preview\PreviewWeatherContext;
use Carbon\CarbonInterface;
use Closure;

/**
 * Resolves one weather.* preview field from {@see OpenWeatherService}.
 */
final class OpenWeatherPreviewSource implements PreviewSource
{
    /** Shown instead of a value OpenWeather could not give. */
    public const Unavailable = '--';

    /**
     * @param  Closure(OpenWeatherCurrent): string  $formatValue
     */
    public function __construct(
        private string $key,
        private OpenWeatherService $weather,
        private PreviewWeatherContext $context,
        private Closure $formatValue,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function resolve(?string $format, CarbonInterface $at): string
    {
        $value = $this->liveValue();

        // No weather to show: the unit of a format ("--C") would only suggest a reading that does not exist.
        if ($value === null) {
            return self::Unavailable;
        }

        if (! is_string($format) || $format === '' || ! str_contains($format, '{value}')) {
            return $value;
        }

        return str_replace('{value}', $value, $format);
    }

    private function liveValue(): ?string
    {
        try {
            return ($this->formatValue)($this->weather->current($this->context->query()));
        } catch (OpenWeatherException) {
            return null;
        }
    }
}
