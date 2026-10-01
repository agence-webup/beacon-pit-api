<?php

namespace App\Support\Preview;

use App\Support\ContentType;
use App\Support\Preview\Contracts\PreviewSource;
use App\Support\Preview\Sources\ClockPreviewSource;
use App\Support\Preview\Sources\OpenWeatherPreviewSources;
use App\Support\Preview\Sources\SamplePreviewSource;
use Carbon\CarbonInterface;
use InvalidArgumentException;

final class PreviewSourceRegistry
{
    /** @var array<string, PreviewSource> */
    private array $sources = [];

    public function __construct(OpenWeatherPreviewSources $weatherSources, bool $includeSampleData = false)
    {
        foreach ($this->defaultSources($weatherSources) as $source) {
            $this->register($source);
        }

        // Sample values for the modules still waiting for their external source.
        if ($includeSampleData) {
            foreach ($this->sampleSources() as $source) {
                $this->register($source);
            }
        }
    }

    public function register(PreviewSource $source): void
    {
        $key = $source->key();

        if ($key === '') {
            throw new InvalidArgumentException('A preview source must declare a non-empty key.');
        }

        if (isset($this->sources[$key])) {
            throw new InvalidArgumentException("Duplicate preview source [{$key}].");
        }

        $this->sources[$key] = $source;
    }

    public function has(string $key): bool
    {
        return isset($this->sources[$key]);
    }

    public function resolve(string $key, ?string $format, CarbonInterface $at): ?string
    {
        if (! $this->has($key)) {
            return null;
        }

        return $this->sources[$key]->resolve($format, $at);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->sources);
    }

    /**
     * @return list<PreviewSource>
     */
    private function defaultSources(OpenWeatherPreviewSources $weatherSources): array
    {
        return [
            new ClockPreviewSource('datetime.time', 'H:i'),
            new ClockPreviewSource('datetime.date', 'd/m/Y'),
            ...$weatherSources->sources(),
        ];
    }

    /**
     * Fake data of the modules in {@see ContentType::awaitingExternalData()}, not registered by default.
     *
     * @return list<PreviewSource>
     */
    private function sampleSources(): array
    {
        return [
            new SamplePreviewSource('event.1.time', '14:30'),
            new SamplePreviewSource('event.1.title', 'REUNION'),
            new SamplePreviewSource('event.2.time', '16:00'),
            new SamplePreviewSource('event.2.title', 'LIVRAISON'),
            new SamplePreviewSource('event.3.time', '18:00'),
            new SamplePreviewSource('event.3.title', 'ASTREINTE'),
            new SamplePreviewSource('stats.orders.today.count', '12'),
            new SamplePreviewSource('stats.orders.week.count', '48'),
            new SamplePreviewSource('stats.orders.month.count', '126'),
            new SamplePreviewSource('stats.orders.today.amount', '860'),
            new SamplePreviewSource('stats.orders.week.amount', '2400'),
            new SamplePreviewSource('stats.orders.month.amount', '9800'),
            new SamplePreviewSource('domotics.temperature', '21'),
            new SamplePreviewSource('domotics.consumption', '850'),
            new SamplePreviewSource('domotics.humidity', '45%'),
            new SamplePreviewSource('domotics.light', 'ON'),
            new SamplePreviewSource('domotics.presence', 'OUI'),
        ];
    }
}
