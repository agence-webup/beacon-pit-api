<?php

namespace App\Http\Requests;

use App\Support\SenderDate;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper($this->input('currency'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'external_id' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'items_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'ordered_at' => ['required', ...SenderDate::rules()],
        ];
    }
}
