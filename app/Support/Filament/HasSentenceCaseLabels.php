<?php

namespace App\Support\Filament;

use Illuminate\Support\Str;

/**
 * French titles take a capital on their first word only: "Journal d’audit", "Créer contenu",
 * where Filament would write "Journal D’audit" and "Créer Contenu".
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
