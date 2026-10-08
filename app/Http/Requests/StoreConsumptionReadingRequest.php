<?php

namespace App\Http\Requests;

use App\Support\ConsumptionKind;
use App\Support\ConsumptionMetric;
use App\Support\SenderDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConsumptionReadingRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'location' => ['required', 'string', 'max:100'],
            'kind' => ['nullable', Rule::in(ConsumptionKind::all())],
            'metric' => ['nullable', Rule::in(ConsumptionMetric::all())],
            'value' => ['required', 'numeric', 'min:0', 'max:999999999.999'],
            'unit' => ['nullable', 'string', 'max:16'],
            'measured_at' => ['nullable', ...SenderDate::rules()],
        ];
    }
}
