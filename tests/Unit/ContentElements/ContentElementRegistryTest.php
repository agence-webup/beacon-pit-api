<?php

namespace Tests\Unit\ContentElements;

use App\Support\ContentElements\ContentElementRegistry;
use App\Support\ContentElements\Definitions\TextElementDefinition;
use App\Support\ContentElementType;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentElementRegistryTest extends TestCase
{
    #[Test]
    public function registry_registers_all_known_element_types(): void
    {
        $registry = app(ContentElementRegistry::class);

        $this->assertSame(ContentElementType::all(), $registry->types());
    }

    #[Test]
    public function registry_labels_match_content_element_type_labels(): void
    {
        $registry = app(ContentElementRegistry::class);

        $this->assertSame(ContentElementType::labels(), $registry->labels());
    }

    #[Test]
    public function registry_throws_for_unknown_type(): void
    {
        $registry = app(ContentElementRegistry::class);

        $this->expectException(InvalidArgumentException::class);

        $registry->get('unknown');
    }

    #[Test]
    public function registry_rejects_duplicate_registrations(): void
    {
        $registry = new ContentElementRegistry;

        $this->expectException(InvalidArgumentException::class);

        $registry->register(new TextElementDefinition);
    }

    #[Test]
    public function default_data_for_each_type_passes_type_specific_validation(): void
    {
        $registry = app(ContentElementRegistry::class);

        foreach ($registry->types() as $type) {
            $data = $registry->defaultDataFor($type);

            $validator = Validator::make(
                ['data' => $data],
                $registry->prefixedDataValidationRulesFor($type),
            );

            $this->assertFalse(
                $validator->fails(),
                "Default data for [{$type}] should be valid: ".json_encode($validator->errors()->all()),
            );
        }
    }

    #[Test]
    public function text_definition_rejects_invalid_align_value(): void
    {
        $registry = app(ContentElementRegistry::class);

        $validator = Validator::make(
            ['data' => ['align' => 'justify']],
            $registry->prefixedDataValidationRulesFor(ContentElementType::Text),
        );

        $this->assertTrue($validator->fails());
    }

    #[Test]
    public function icon_definition_rejects_invalid_color(): void
    {
        $registry = app(ContentElementRegistry::class);

        $validator = Validator::make(
            ['data' => ['icon' => 'sun', 'color' => 'not-a-color']],
            $registry->prefixedDataValidationRulesFor(ContentElementType::Icon),
        );

        $this->assertTrue($validator->fails());
    }

    #[Test]
    public function each_definition_exposes_filament_field_metadata(): void
    {
        $registry = app(ContentElementRegistry::class);

        foreach ($registry->all() as $definition) {
            $fields = $definition->filamentFields();

            $this->assertNotEmpty($fields, "Definition [{$definition->type()}] should expose Filament field metadata.");

            foreach ($fields as $field) {
                $this->assertArrayHasKey('key', $field);
                $this->assertArrayHasKey('component', $field);
                $this->assertArrayHasKey('label', $field);
            }
        }
    }
}
