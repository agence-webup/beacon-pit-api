<?php

namespace App\Support\Preview;

/**
 * OpenWeather city query for the content currently being rasterized.
 */
final class PreviewWeatherContext
{
    private ?string $query = null;

    public function use(string $query): void
    {
        $this->query = trim($query) === '' ? null : trim($query);
    }

    public function clear(): void
    {
        $this->query = null;
    }

    public function query(): ?string
    {
        return $this->query;
    }
}
