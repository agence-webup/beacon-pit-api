<?php

namespace App\Support\Modules;

/**
 * Module identity and parameters stored on a content so the module can be edited again.
 */
final readonly class ModuleSettings
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public string $module,
        public array $parameters,
    ) {}

    /**
     * @return array{module: string, parameters: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'module' => $this->module,
            'parameters' => $this->parameters,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $settings
     */
    public static function fromArray(?array $settings): ?self
    {
        if ($settings === null) {
            return null;
        }

        $module = $settings['module'] ?? null;
        $parameters = $settings['parameters'] ?? null;

        if (! is_string($module) || $module === '' || ! is_array($parameters)) {
            return null;
        }

        return new self($module, $parameters);
    }
}
