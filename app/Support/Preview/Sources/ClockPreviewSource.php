<?php

namespace App\Support\Preview\Sources;

use App\Support\Locale;
use App\Support\Preview\Contracts\PreviewSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class ClockPreviewSource implements PreviewSource
{
    public function __construct(
        private string $key,
        private string $defaultFormat,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function resolve(?string $format, CarbonInterface $at): string
    {
        return Carbon::parse($at)
            ->timezone((string) config('app.display_timezone'))
            ->format(Locale::localizeDate($format ?: $this->defaultFormat));
    }
}
