<?php

namespace App\Support\ContentElements;

/**
 * Filament form component kinds referenced by {@see Contracts\ContentElementDefinition::filamentFields()}.
 */
final class FilamentFieldType
{
    public const Text = 'text';

    public const Textarea = 'textarea';

    public const Select = 'select';

    public const Color = 'color';

    public const Number = 'number';

    public const Toggle = 'toggle';

    public const KeyValue = 'key_value';

    public const Repeater = 'repeater';
}
