<?php

namespace Tests\Unit\Modules;

use App\Support\ContentType;
use App\Support\Modules\Definitions\DatetimeModuleDefinition;
use App\Support\Modules\ModuleRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Modules\FixtureModuleDefinition;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    #[Test]
    public function registry_registers_the_datetime_module(): void
    {
        $registry = app(ModuleRegistry::class);

        $this->assertContains(ContentType::Datetime, $registry->types());
        $this->assertSame(ContentType::Datetime, $registry->get(ContentType::Datetime)->contentType());
        $this->assertSame('Date / heure', $registry->labels()[ContentType::Datetime]);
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

        $this->assertSame(ContentType::Datetime, $registry->types()[0]);
        $this->assertSame('fixture-text', $registry->types()[array_key_last($registry->types())]);
        $this->assertInstanceOf(DatetimeModuleDefinition::class, $registry->all()[0]);
        $this->assertInstanceOf(FixtureModuleDefinition::class, $registry->get('fixture-text'));
        $this->assertSame('Texte fixe', $registry->labels()['fixture-text']);
        $this->assertSame(
            'Module de test qui produit un texte.',
            $registry->descriptions()['fixture-text'],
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
