<?php

namespace App\Support\Preview\Sources;

use App\Support\Preview\Contracts\PreviewSource;
use Carbon\CarbonInterface;
use Closure;

/**
 * A value computed from stored data each time the panel is rendered.
 *
 * A format containing `{value}` is applied to the value. When there is no usable value (nothing reported, or
 * too old) the panel shows `--` whatever the format, so a mask like `{value}°` never prints a made-up number.
 */
final class LivePreviewSource implements PreviewSource
{
    public const Missing = '--';

    /**
     * @param  Closure(CarbonInterface): ?string  $value
     */
    public function __construct(
        private string $key,
        private Closure $value,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function resolve(?string $format, CarbonInterface $at): string
    {
        $value = ($this->value)($at);

        if ($value === null) {
            return self::Missing;
        }

        if (! is_string($format) || $format === '' || ! str_contains($format, '{value}')) {
            return $value;
        }

        return str_replace('{value}', $value, $format);
    }
}
