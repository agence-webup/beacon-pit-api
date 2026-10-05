<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ModulePresetRegistry;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModulePresetRegistryTest extends TestCase
{
    #[Test]
    public function every_preset_targets_a_module_and_valid_parameters(): void
    {
        $presets = app(ModulePresetRegistry::class);
        $modules = app(ModuleRegistry::class);

        $this->assertNotEmpty($presets->all());

        foreach ($presets->all() as $preset) {
            // A composition has no default: it needs one to be chosen.
            if ($preset->module === 'composition') {
                continue;
            }

            $definition = $modules->get($preset->module);
            $parameters = array_replace($definition->defaultParameters(), $preset->parameters);
            $validator = Validator::make($parameters, $definition->parameterValidationRules());

            $this->assertFalse($validator->fails(), $preset->key.' '.json_encode($validator->errors()->all()));
            $this->assertNotEmpty($definition->elements($parameters), $preset->key);
            $this->assertNotSame('', $preset->label);
        }
    }

    #[Test]
    public function clock_preset_shows_only_the_time(): void
    {
        $preset = app(ModulePresetRegistry::class)->get('clock');
        $definition = app(ModuleRegistry::class)->get($preset->module);
        $elements = $definition->elements(array_replace($definition->defaultParameters(), $preset->parameters));

        $this->assertCount(1, $elements);
        $this->assertSame('datetime.time', $elements[0]->data['source']);
    }

    #[Test]
    public function unknown_preset_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown module preset [missing].');

        app(ModulePresetRegistry::class)->get('missing');
    }
}
