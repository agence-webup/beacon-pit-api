<?php

namespace App\Http\Requests;

use App\Support\Preview\Panel;
use Illuminate\Foundation\Http\FormRequest;

class StorePixelArtRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'drawing' => ['present', 'array', 'max:'.(Panel::Width * Panel::Height * 2)],
            'drawing.*.x' => ['required', 'integer', 'between:0,'.(Panel::Width - 1)],
            'drawing.*.y' => ['required', 'integer', 'between:0,'.(Panel::Height - 1)],
            'drawing.*.r' => ['required', 'integer', 'between:0,255'],
            'drawing.*.g' => ['required', 'integer', 'between:0,255'],
            'drawing.*.b' => ['required', 'integer', 'between:0,255'],
        ];
    }
}
