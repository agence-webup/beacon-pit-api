<?php

namespace App\Http\Requests;

use App\Support\AlertLevel;
use App\Support\Display\DisplayBlink;
use App\Support\SenderDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAlertRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'external_id' => ['nullable', 'string', 'max:100'],
            'level' => ['required', Rule::in(AlertLevel::all())],
            'behavior' => ['nullable', Rule::in([DisplayBlink::Static, DisplayBlink::Blink])],
            'title' => ['required', 'string', 'max:120'],
            'detail' => ['nullable', 'string', 'max:2000'],
            'displays' => ['nullable', 'array', 'max:50'],
            'displays.*' => ['required', 'string', 'distinct', Rule::exists('displays', 'identifier')],
            'occurred_at' => ['nullable', ...SenderDate::rules()],
        ];
    }
}
