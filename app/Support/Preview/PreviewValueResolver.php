<?php

namespace App\Support\Preview;

use App\Models\ContentElement;
use App\Support\Translatable;
use Carbon\CarbonInterface;

/**
 * Turns a scene element into the string the panel should show.
 *
 * A known dynamic source wins over static text. Unknown sources fall back
 * to that static text so the preview never prints the source identifier.
 */
final class PreviewValueResolver
{
    public function __construct(private PreviewSourceRegistry $sources) {}

    public function resolve(ContentElement $element, CarbonInterface $at): string
    {
        $data = is_array($element->data) ? $element->data : [];
        $source = $data['source'] ?? null;
        $format = is_string($data['format'] ?? null) && $data['format'] !== '' ? $data['format'] : null;

        if (is_string($source) && $source !== '') {
            $resolved = $this->sources->resolve($source, $format, $at);

            if ($resolved !== null) {
                return $resolved;
            }
        }

        return Translatable::resolve($data['text'] ?? null);
    }
}
