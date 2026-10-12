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

    /** Two buttons turning a picture a quarter turn left or right; a module parameter stores 0, 90, 180 or 270. */
    public const Rotation = 'rotation';

    public const KeyValue = 'key_value';

    public const Repeater = 'repeater';

    /** A searchable choice among the saved compositions; a module parameter stores the composition id. */
    public const Composition = 'composition';

    /** A choice between the latest drawing of the website and a drawing made in the admin; a module parameter stores `latest` or the drawing id. */
    public const PixelArt = 'pixel-art';
}
