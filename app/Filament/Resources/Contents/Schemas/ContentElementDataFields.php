<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Support\ContentElements\ContentElementRegistry;
use App\Support\ContentElements\FilamentFieldType;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use InvalidArgumentException;

final class ContentElementDataFields
{
    public function __construct(private ContentElementRegistry $registry) {}

    /**
     * @return list<Field>
     */
    public function componentsFor(?string $type): array
    {
        if (! is_string($type) || ! $this->registry->has($type)) {
            return [];
        }

        $definition = $this->registry->get($type);

        return array_map(
            fn (array $field): Field => $this->component(
                $field,
                $definition->dataValidationRules(),
                $definition->defaultData(),
            ),
            $definition->filamentFields(),
        );
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<mixed>>  $rules
     * @param  array<string, mixed>  $defaults
     */
    private function component(array $field, array $rules, array $defaults, bool $nested = false): Field
    {
        $name = $nested ? (string) $field['key'] : 'data.'.$field['key'];
        $fieldRules = $nested ? [] : ($rules[$field['key']] ?? []);

        $component = match ($field['component']) {
            FilamentFieldType::Text => TextInput::make($name),
            FilamentFieldType::Textarea => Textarea::make($name),
            FilamentFieldType::Select => Select::make($name)
                ->options($field['options'] ?? [])
                ->native(false),
            FilamentFieldType::Color => ColorPicker::make($name),
            FilamentFieldType::Number => $this->number($name, $field),
            FilamentFieldType::Toggle => Toggle::make($name),
            FilamentFieldType::KeyValue => KeyValue::make($name)
                ->keyLabel(__('Clé'))
                ->valueLabel(__('Valeur'))
                ->columnSpanFull(),
            FilamentFieldType::Repeater => $this->repeater($name, $field, $rules),
            default => throw new InvalidArgumentException("Unknown content element field component [{$field['component']}]."),
        };

        $component->label((string) $field['label']);

        if ($fieldRules !== []) {
            $component->rules($fieldRules);
        }

        if ($field['required'] ?? false) {
            $component->required();
        }

        if (array_key_exists('default', $field) || array_key_exists($field['key'], $defaults)) {
            $component->default($field['default'] ?? $defaults[$field['key']]);
        }

        if (isset($field['helperText'])) {
            $component->helperText($field['helperText']);
        }

        if (isset($field['placeholder']) && method_exists($component, 'placeholder')) {
            $component->placeholder($field['placeholder']);
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function number(string $name, array $field): TextInput
    {
        $input = TextInput::make($name)->numeric();
        $step = $field['step'] ?? null;

        if (is_numeric($step) && floor((float) $step) !== (float) $step) {
            $input->step($step);
        } else {
            $input->integer();
        }

        if (isset($field['min'])) {
            $input->minValue($field['min']);
        }

        if (isset($field['max'])) {
            $input->maxValue($field['max']);
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<mixed>>  $rules
     */
    private function repeater(string $name, array $field, array $rules): Repeater
    {
        $schema = $field['schema'] ?? [];

        if ($schema === []) {
            throw new InvalidArgumentException("Repeater field [{$field['key']}] must declare a schema.");
        }

        return Repeater::make($name)
            ->schema(array_map(
                fn (array $item): Field => $this->component($item, $rules, [], nested: true),
                $schema,
            ))
            ->addActionLabel(__('Ajouter un élément'))
            ->columnSpanFull();
    }
}
