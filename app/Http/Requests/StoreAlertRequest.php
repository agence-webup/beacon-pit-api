<?php

namespace App\Http\Requests;

use App\Support\AlertLevel;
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
            'title' => ['required', 'string', 'max:120'],
            'detail' => ['nullable', 'string', 'max:2000'],
            'occurred_at' => ['nullable', 'date'],
        ];
    }
}
