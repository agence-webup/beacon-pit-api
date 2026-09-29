<?php

namespace App\Support\Modules;

use App\Support\Preview\ModulePreview;

/**
 * Resolves the module form into the parameters {@see ContentModuleSync} already understands.
 */
final class ContentModuleFormState
{
    public const Custom = 'custom';

    public const Free = 'free';

    public function __construct(
        private ModuleRegistry $modules,
        private ModulePresetRegistry $presets,
        private ModulePreview $preview,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{module: string|null, parameters: array<string, mixed>}
     */
    public function resolve(?string $preset, ?string $module, array $parameters): array
    {
        $parameters = array_filter(
            $parameters,
            fn (mixed $value): bool => $value !== null,
        );

        if ($preset === self::Free) {
            return [
                'module' => null,
                'parameters' => [],
            ];
        }

        $moduleKey = null;
        $presetParameters = [];

        if (is_string($preset) && $this->presets->has($preset)) {
            $chosen = $this->presets->get($preset);
            $moduleKey = $chosen->module;
            $presetParameters = $chosen->parameters;
        } elseif ($preset === self::Custom && is_string($module) && $this->modules->has($module)) {
            $moduleKey = $module;
        }

        if ($moduleKey === null) {
            return [
                'module' => null,
                'parameters' => [],
            ];
        }

        $allowed = array_flip(array_keys($this->modules->parameterValidationRulesFor($moduleKey)));

        return [
            'module' => $moduleKey,
            'parameters' => array_replace(
                $this->modules->defaultParametersFor($moduleKey),
                array_intersect_key($presetParameters, $allowed),
                array_intersect_key($parameters, $allowed),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function fill(array $data): array
    {
        $settings = ModuleSettings::fromArray(is_array($data['settings'] ?? null) ? $data['settings'] : null);

        if ($settings === null || ! $this->modules->has($settings->module)) {
            $data['preset'] = self::Free;
            $data['module'] = null;
            $data['parameters'] = [];

            return $data;
        }

        $data['preset'] = self::Custom;
        $data['module'] = $settings->module;
        $data['parameters'] = $settings->parameters;

        return $data;
    }

    /**
     * @return list<string>
     */
    public function choiceKeys(): array
    {
        return array_map(
            fn (array $choice): string => $choice['key'],
            $this->choices(),
        );
    }

    /**
     * @return list<array{key: string, label: string, description: string, svg: string|null}>
     */
    public function choices(): array
    {
        $choices = [];

        foreach ($this->presets->all() as $preset) {
            $resolved = $this->resolve($preset->key, null, []);

            $choices[] = [
                'key' => $preset->key,
                'label' => $preset->label,
                'description' => $preset->description,
                'svg' => $this->preview->svg($resolved['module'], $resolved['parameters'], 2),
            ];
        }

        $choices[] = [
            'key' => self::Custom,
            'label' => 'Personnaliser un module',
            'description' => 'Choisir un module et régler ses paramètres.',
            'svg' => null,
        ];

        $choices[] = [
            'key' => self::Free,
            'label' => 'Éléments libres',
            'description' => 'Composer le contenu avec les éléments graphiques, après l’enregistrement.',
            'svg' => null,
        ];

        return $choices;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function describe(string $module, array $parameters): string
    {
        if (! $this->modules->has($module)) {
            return '';
        }

        $definition = $this->modules->get($module);
        $resolved = array_replace($definition->defaultParameters(), $parameters);
        $lines = [];

        foreach ($definition->filamentFields() as $field) {
            $lines[] = $field['label'].' : '.$this->displayValue($resolved[$field['key']] ?? null, $field);
        }

        return implode(' · ', $lines);
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function displayValue(mixed $value, array $field): string
    {
        if (is_bool($value)) {
            return $value ? 'Oui' : 'Non';
        }

        $options = is_array($field['options'] ?? null) ? $field['options'] : [];

        if (is_array($value)) {
            $labels = array_map(
                fn (mixed $item): string => is_string($item) ? (string) ($options[$item] ?? $item) : '',
                $value,
            );

            return implode(', ', array_filter($labels, fn (string $label): bool => $label !== ''));
        }

        if (is_string($value) && isset($options[$value])) {
            return (string) $options[$value];
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return '—';
    }
}
