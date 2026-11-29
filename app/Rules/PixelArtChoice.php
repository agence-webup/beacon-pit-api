<?php

namespace App\Rules;

use App\Models\PixelArt;
use App\Support\Modules\Definitions\PixelArtModuleDefinition;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * What the pixel art module can show: the latest drawing of the website, or a drawing made in the admin.
 */
final class PixelArtChoice implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === PixelArtModuleDefinition::Latest) {
            return;
        }

        $isAdminDrawing = is_numeric($value)
            && PixelArt::query()->whereKey((int) $value)->where('source', PixelArt::SourceAdmin)->exists();

        if (! $isAdminDrawing) {
            $fail(__('Ce dessin n’existe pas.'));
        }
    }
}
