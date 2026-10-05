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

    /** A file upload; a module parameter stores the path of the stored file. */
    public const File = 'file';

    public const Number = 'number';

    public const Toggle = 'toggle';

    public const KeyValue = 'key_value';

    public const Repeater = 'repeater';

    /** A searchable choice among the saved compositions; a module parameter stores the composition id. */
    public const Composition = 'composition';
}
