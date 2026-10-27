<?php

namespace App\Support\Modules\Contracts;

use App\Models\Content;
use App\Support\Modules\ModuleElementBlueprint;
use Illuminate\Contracts\Validation\ValidationRule;

interface ModuleDefinition
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    /**
     * Functional content type stored on {@see Content::$content_type}.
     */
    public function contentType(): string;

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array;

    /**
     * Validation rules for the module parameters stored in content settings.
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array;

    /**
     * Metadata used to build the Filament fields for this module's parameters.
     *
     * @return list<array{
     *     key: string,
     *     component: string,
     *     label: string,
     *     required?: bool,
     *     drawn?: bool,
     *     translatable?: bool,
     *     default?: mixed,
     *     options?: array<string, string>,
     *     min?: int|float,
     *     max?: int|float,
     *     step?: int|float,
     *     helperText?: string,
     *     placeholder?: string,
     *     rows?: int,
     *     columnSpan?: string,
     * }>
     */
    public function filamentFields(): array;

    /**
     * Graphical elements produced for a resolved parameter set.
     *
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array;
}
