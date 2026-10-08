<?php

namespace App\Http\Requests;

use App\Support\DomoticsMetric;
use App\Support\SenderDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDomoticsReadingRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $metric = $this->input('metric');

        return [
            'location' => ['required', 'string', 'max:100'],
            'metric' => ['required', Rule::in(DomoticsMetric::all())],
            'value' => [
                'required',
                'numeric',
                $metric === DomoticsMetric::Humidity ? 'between:0,100' : 'between:-50,100',
            ],
            'measured_at' => ['nullable', ...SenderDate::rules()],
        ];
    }
}
