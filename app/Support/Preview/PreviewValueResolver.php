<?php

namespace App\Support\Preview;

use App\Models\ContentElement;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Turns a scene element into the string the panel should show.
 *
 * A known dynamic source wins over static text. Unknown sources fall back
 * to that static text so the preview never prints the source identifier.
 */
final class PreviewValueResolver
{
    public function resolve(ContentElement $element, CarbonInterface $at): string
    {
        $data = is_array($element->data) ? $element->data : [];
        $source = $data['source'] ?? null;
        $format = is_string($data['format'] ?? null) && $data['format'] !== '' ? $data['format'] : null;

        if (is_string($source) && $source !== '') {
            $resolved = $this->fromSource($source, $format, $at);

            if ($resolved !== null) {
                return $resolved;
            }
        }

        $text = $data['text'] ?? null;

        return is_string($text) ? $text : '';
    }

    private function fromSource(string $source, ?string $format, CarbonInterface $at): ?string
    {
        $moment = Carbon::parse($at)->timezone((string) config('app.display_timezone'));

        return match ($source) {
            'datetime.time' => $moment->format($format ?? 'H:i'),
            'datetime.date' => $moment->format($format ?? 'd/m/Y'),
            default => null,
        };
    }
}
