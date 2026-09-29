<?php

namespace App\Support\Modules;

/**
 * Named parameter set for an existing module. Nothing is stored on its own.
 */
final readonly class ModulePreset
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $module,
        public array $parameters,
    ) {}
}
