<?php

namespace App\Support\ContentElements\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ValidatesElementData
{
    /**
     * @return list<ValidationRule|string>
     */
    protected function optionalHexColorRules(): array
    {
        return ['nullable', 'string', 'regex:/^#?[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/'];
    }

    /**
     * @return list<ValidationRule|string>
     */
    protected function optionalPositiveIntegerRules(): array
    {
        return ['nullable', 'integer', 'min:1'];
    }

    /**
     * @return list<ValidationRule|string>
     */
    protected function optionalOpacityRules(): array
    {
        return ['nullable', 'numeric', 'min:0', 'max:1'];
    }

    /**
     * @return list<ValidationRule|string>
     */
    protected function optionalStringRules(int $max = 255): array
    {
        return ['nullable', 'string', 'max:'.$max];
    }

    /**
     * @param  list<string>  $allowed
     * @return list<ValidationRule|string>
     */
    protected function optionalInRules(array $allowed): array
    {
        return ['nullable', 'string', Rule::in($allowed)];
    }
}
