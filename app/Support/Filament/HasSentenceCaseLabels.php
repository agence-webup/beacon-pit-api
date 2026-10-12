<?php

namespace App\Support\Filament;

use Illuminate\Support\Str;

/**
 * French titles take a capital on their first word only: "Journal des diffusions", "Créer contenu",
 * where Filament would write "Journal Des Diffusions" and "Créer Contenu".
 */
trait HasSentenceCaseLabels
{
    /**
     * Placed inside a sentence ("Créer :label"), so it stays as written.
     */
    public static function getTitleCaseModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
