<?php

namespace Tests\Unit\Modules;

use App\Support\ContentType;
use App\Support\Modules\ModuleRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Modules\FixtureModuleDefinition;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    #[Test]
    public function registry_starts_without_built_in_modules(): void
    {
        $this->assertSame([], app(ModuleRegistry::class)->types());
    }

    #[Test]
    public function registry_is_shared_across_resolutions(): void
    {
        $registry = app(ModuleRegistry::class);
        $registry->register(new FixtureModuleDefinition);

        $this->assertTrue(app(ModuleRegistry::class)->has('fixture-text'));
    }

    #[Test]
    public function registry_exposes_labels_descriptions_and_defaults(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new FixtureModuleDefinition);

        $this->assertSame(['fixture-text'], $registry->types());
        $this->assertInstanceOf(FixtureModuleDefinition::class, $registry->all()[0]);
        $this->assertSame(['fixture-text' => 'Texte fixe'], $registry->labels());
        $this->assertSame(
            ['fixture-text' => 'Module de test qui produit un texte.'],
            $registry->descriptions(),
        );
        $this->assertSame(['message' => 'Bonjour'], $registry->defaultParametersFor('fixture-text'));
        $this->assertSame(ContentType::Drawing, $registry->get('fixture-text')->contentType());
        $this->assertArrayHasKey('message', $registry->parameterValidationRulesFor('fixture-text'));
    }

    #[Test]
    public function registry_exposes_filament_field_metadata(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new FixtureModuleDefinition);

        $definition = $registry->get('fixture-text');

        $field = $definition->filamentFields()[0];

        $this->assertSame('message', $field['key']);
        $this->assertSame('text', $field['component']);
        $this->assertSame('Message', $field['label']);
    }

    #[Test]
    public function registry_throws_for_unknown_module(): void
    {
        $registry = new ModuleRegistry;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown display module [missing].');

        $registry->get('missing');
    }

    #[Test]
    public function registry_rejects_an_empty_key(): void
    {
        $registry = new ModuleRegistry;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('non-empty key');

        $registry->register(new FixtureModuleDefinition(key: ''));
    }

    #[Test]
    public function registry_rejects_duplicate_registrations(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new FixtureModuleDefinition);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate display module definition for key [fixture-text].');

        $registry->register(new FixtureModuleDefinition);
    }

    #[Test]
    public function registry_rejects_an_unknown_content_type(): void
    {
        $registry = new ModuleRegistry;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown content type [not-a-type]');

        $registry->register(new FixtureModuleDefinition(contentType: 'not-a-type'));
    }

    #[Test]
    public function registry_rejects_a_default_that_has_no_validation_rule(): void
    {
        $registry = new ModuleRegistry;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('defaults [extra] without validation rules');

        $registry->register(new FixtureModuleDefinition(
            defaultParameters: ['message' => 'Bonjour', 'extra' => true],
        ));
    }
}
