<?php

namespace App\Support\Modules\Contracts;

use App\Support\Translatable;

/**
 * A module whose texts are written once per language ({@see Translatable}).
 */
interface HasTranslatableParameters
{
    /**
     * The parameters holding such a text.
     *
     * @return list<string>
     */
    public function translatableParameters(): array;
}
