<?php

namespace App\Support\Modules;

use App\Models\Content;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\Modules\Contracts\ModuleDefinition;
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
        $this->validateParameters($definition, $parameters);

        $blueprints = $definition->elements($parameters);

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
     */
    private function validateParameters(ModuleDefinition $definition, array $parameters): void
    {
        $rules = $definition->parameterValidationRules();
        $validator = Validator::make($parameters, $rules);
        $validator->fails();

        foreach (array_diff(array_keys($parameters), array_keys($rules)) as $key) {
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
