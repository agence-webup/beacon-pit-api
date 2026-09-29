<?php

namespace App\Support\Preview\Contracts;

use Carbon\CarbonInterface;

interface PreviewSource
{
    public function key(): string;

    public function resolve(?string $format, CarbonInterface $at): string;
}
