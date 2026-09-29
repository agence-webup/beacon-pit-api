<?php

namespace App\Support\ContentElements\Contracts;

use App\Models\ContentElement;
use Illuminate\Contracts\Validation\ValidationRule;

interface ContentElementDefinition
{
    public function type(): string;

    public function label(): string;

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array;

    /**
     * Validation rules for keys inside the JSON {@see ContentElement::$data} column.
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRules(): array;

    /**
     * Metadata used to build the Filament fields stored in {@see ContentElement::$data}.
     *
     * @return list<array{
     *     key: string,
     *     component: string,
     *     label: string,
     *     required?: bool,
     *     default?: mixed,
     *     options?: array<string, string>,
     *     min?: int|float,
     *     max?: int|float,
     *     step?: int|float,
     *     helperText?: string,
     *     placeholder?: string,
     *     schema?: list<array<string, mixed>>,
     * }>
     */
    public function filamentFields(): array;
}
