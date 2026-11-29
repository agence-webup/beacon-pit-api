<?php

namespace App\Support\Modules;

use App\Models\Content;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\Locale;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Translatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Validates module parameters and regenerates the content elements they describe.
 *
 * The module parameters stored on the content are the source of truth. Editing a
 * module runs this sync again instead of patching elements one by one.
 */
final class ContentModuleSync
{
    public function __construct(
        private ModuleRegistry $modules,
        private ContentElementRegistry $elements,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function sync(Content $content, string $module, array $parameters): Content
    {
        if (! $content->exists) {
            throw new InvalidArgumentException('Content must be persisted before syncing a module.');
        }

        $definition = $this->modules->get($module);
        $parameters = array_replace($definition->defaultParameters(), $parameters);
        $parameters = $this->normalizeTranslatable($module, $parameters);
        $this->validateParameters($definition, $parameters);

        // The stored elements are the ones of the default language; a display in another language draws its own.
        $blueprints = $definition->elements($this->modules->parametersForLocale($module, $parameters, Locale::default()));

        foreach ($blueprints as $blueprint) {
            $this->assertBlueprint($definition, $blueprint);
        }

        DB::transaction(function () use ($content, $definition, $module, $parameters, $blueprints): void {
            $content->fill([
                'content_type' => $definition->contentType(),
                'settings' => (new ModuleSettings($module, $parameters))->toArray(),
            ])->save();

            $content->elements()->delete();

            foreach ($blueprints as $blueprint) {
                $content->elements()->create($blueprint->toAttributes());
            }
        });

        return $content->refresh()->load('elements');
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function normalizeTranslatable(string $module, array $parameters): array
    {
        foreach ($this->modules->translatableParametersFor($module) as $parameter) {
            if (array_key_exists($parameter, $parameters) && (is_array($parameters[$parameter]) || is_string($parameters[$parameter]))) {
                $parameters[$parameter] = Translatable::normalize($parameters[$parameter]);
            }
        }

        return $parameters;
    }

    /**
     * The rules of a text written in several languages: the default language is required like the text was, the
     * others are optional and follow the same limits.
     *
     * @param  array<string, list<ValidationRule|string>>  $rules
     * @param  array<string, mixed>  $parameters
     * @return array<string, list<ValidationRule|string>>
     */
    private function translatableRules(string $module, array $rules, array $parameters): array
    {
        foreach ($this->modules->translatableParametersFor($module) as $parameter) {
            if (! is_array($parameters[$parameter] ?? null)) {
                continue;
            }

            $optional = ['nullable', ...array_values(array_filter($rules[$parameter], fn (mixed $rule): bool => $rule !== 'required'))];

            $rules[$parameter.'.'.Locale::default()] = $rules[$parameter];
            unset($rules[$parameter]);

            foreach (array_diff(Locale::all(), [Locale::default()]) as $locale) {
                $rules[$parameter.'.'.$locale] = $optional;
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function validateParameters(ModuleDefinition $definition, array $parameters): void
    {
        $declared = $definition->parameterValidationRules();
        $rules = $this->translatableRules($definition->key(), $declared, $parameters);
        $validator = Validator::make($parameters, $rules);
        $validator->fails();

        foreach (array_diff(array_keys($parameters), array_keys($declared)) as $key) {
            $validator->errors()->add((string) $key, "Unexpected module parameter [{$key}].");
        }

        if ($validator->errors()->isNotEmpty()) {
            throw new ValidationException($validator);
        }
    }

    private function assertBlueprint(ModuleDefinition $definition, ModuleElementBlueprint $blueprint): void
    {
        $module = $definition->key();

        if (! $this->elements->has($blueprint->elementType)) {
            throw new InvalidArgumentException("Module [{$module}] generated unknown element type [{$blueprint->elementType}].");
        }

        $rules = $this->elements->dataValidationRulesFor($blueprint->elementType);
        $unknownKeys = array_diff(array_keys($blueprint->data), array_keys($rules));

        if ($unknownKeys !== []) {
            $keys = implode(', ', $unknownKeys);

            throw new InvalidArgumentException("Module [{$module}] generated unknown data [{$keys}] for element [{$blueprint->elementType}].");
        }

        $validator = Validator::make($blueprint->data, $rules);

        if ($validator->fails()) {
            $messages = implode(' ', $validator->errors()->all());

            throw new InvalidArgumentException("Module [{$module}] generated invalid data for element [{$blueprint->elementType}]: {$messages}");
        }
    }
}
