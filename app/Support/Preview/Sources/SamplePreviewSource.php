<?php

namespace App\Support\Preview\Sources;

use App\Support\Preview\Contracts\PreviewSource;
use Carbon\CarbonInterface;

/**
 * Fixed sample used until a live provider exists for this source.
 *
 * A format containing `{value}` is applied to the sample. Any other format
 * is ignored so a date mask cannot leak onto the panel.
 */
final class SamplePreviewSource implements PreviewSource
{
    public function __construct(
        private string $key,
        private string $sample,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function resolve(?string $format, CarbonInterface $at): string
    {
        if (! is_string($format) || $format === '' || ! str_contains($format, '{value}')) {
            return $this->sample;
        }

        return str_replace('{value}', $this->sample, $format);
    }
}
