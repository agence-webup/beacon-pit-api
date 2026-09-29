<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Modules\FixtureModuleDefinition;
use Tests\TestCase;

class ContentModuleSyncTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function sync_stores_resolved_parameters_and_replaces_elements(): void
    {
        $content = Content::factory()->create([
            'name' => 'Accueil',
            'content_type' => ContentType::Weather,
            'enabled' => true,
        ]);
        $previous = ContentElement::factory()->for($content)->create();

        $synced = $this->syncer()->sync($content, 'fixture-text', ['message' => 'Salon']);

        $this->assertSame('Accueil', $synced->name);
        $this->assertTrue($synced->enabled);
        $this->assertSame(ContentType::Drawing, $synced->content_type);
        $this->assertSame('fixture-text', $synced->settings['module']);
        $this->assertSame(['message' => 'Salon'], $this->sorted($synced->settings['parameters']));
        $this->assertSame('fixture-text', $synced->moduleSettings()->module);
        $this->assertSame(['message' => 'Salon'], $this->sorted($synced->moduleSettings()->parameters));

        $this->assertDatabaseMissing('content_elements', ['id' => $previous->id]);
        $this->assertDatabaseHas('content_elements', [
            'content_id' => $content->id,
            'element_type' => ContentElementType::Text,
            'position_x' => 0,
            'position_y' => 8,
            'width' => 64,
            'height' => 8,
            'color' => '#FFFFFF',
            'sort_order' => 0,
        ]);
        $this->assertCount(1, $synced->elements);
        $this->assertSame([
            'align' => 'left',
            'color' => '#FFFFFF',
            'size' => 8,
            'text' => 'Salon',
        ], $this->sorted($synced->elements->sole()->data));
    }

    #[Test]
    public function sync_keeps_default_parameters_the_caller_omits(): void
    {
        $content = Content::factory()->create();
        $definition = new FixtureModuleDefinition(
            defaultParameters: ['message' => 'Bonjour', 'align' => 'left'],
            parameterValidationRules: [
                'message' => ['required', 'string', 'max:32'],
                'align' => ['required', 'string'],
            ],
        );

        $synced = $this->syncer($definition)->sync($content, 'fixture-text', [
            'message' => 'Salon',
        ]);

        $this->assertSame([
            'align' => 'left',
            'message' => 'Salon',
        ], $this->sorted($synced->settings['parameters']));
        $this->assertSame('Salon', $synced->elements->sole()->data['text']);
    }

    #[Test]
    public function sync_uses_the_default_message_when_no_parameters_are_given(): void
    {
        $content = Content::factory()->create();

        $synced = $this->syncer()->sync($content, 'fixture-text', []);

        $this->assertSame(['message' => 'Bonjour'], $synced->settings['parameters']);
        $this->assertSame('Bonjour', $synced->elements->sole()->data['text']);
    }

    #[Test]
    public function sync_persists_every_generated_element_in_order(): void
    {
        $content = Content::factory()->create();
        $definition = new FixtureModuleDefinition(
            elements: fn (array $parameters): array => [
                new ModuleElementBlueprint(
                    elementType: ContentElementType::Text,
                    positionX: 0,
                    positionY: 0,
                    width: 64,
                    height: 8,
                    data: ['text' => 'Un'],
                    sortOrder: 0,
                ),
                new ModuleElementBlueprint(
                    elementType: ContentElementType::Text,
                    positionX: 0,
                    positionY: 16,
                    width: 64,
                    height: 8,
                    data: ['text' => 'Deux'],
                    sortOrder: 1,
                ),
            ],
        );

        $synced = $this->syncer($definition)->sync($content, 'fixture-text', []);

        $this->assertSame(['Un', 'Deux'], $synced->elements->pluck('data.text')->all());
        $this->assertSame([0, 1], $synced->elements->pluck('sort_order')->all());
    }

    #[Test]
    public function sync_rejects_invalid_parameters_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Weather,
        ]);
        $element = ContentElement::factory()->for($content)->create();

        try {
            $this->syncer()->sync($content, 'fixture-text', ['message' => '']);
            $this->fail('Invalid module parameters should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('message', $exception->errors());
        }

        $content->refresh();

        $this->assertSame(ContentType::Weather, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertNull($content->moduleSettings());
        $this->assertModelExists($element);
        $this->assertDatabaseCount('content_elements', 1);
    }

    #[Test]
    public function sync_rejects_an_unexpected_parameter_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Weather,
        ]);
        ContentElement::factory()->for($content)->create();

        try {
            $this->syncer()->sync($content, 'fixture-text', [
                'message' => 'Salon',
                'city' => 'Troyes',
            ]);
            $this->fail('Unexpected module parameters should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['Unexpected module parameter [city].'],
                $exception->errors()['city'],
            );
        }

        $content->refresh();

        $this->assertSame(ContentType::Weather, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertDatabaseCount('content_elements', 1);
    }

    #[Test]
    public function sync_rejects_an_unsaved_content(): void
    {
        $content = Content::factory()->make();

        try {
            $this->syncer()->sync($content, 'fixture-text', []);
            $this->fail('An unsaved content should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Content must be persisted before syncing a module.', $exception->getMessage());
        }

        $this->assertDatabaseCount('contents', 0);
        $this->assertDatabaseCount('content_elements', 0);
    }

    #[Test]
    public function sync_rejects_an_unknown_module_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Weather,
        ]);

        try {
            $this->syncer()->sync($content, 'missing', []);
            $this->fail('An unknown module should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Unknown display module [missing].', $exception->getMessage());
        }

        $content->refresh();

        $this->assertSame(ContentType::Weather, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertDatabaseCount('content_elements', 0);
    }

    #[Test]
    public function sync_rejects_invalid_generated_elements_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Weather,
        ]);
        $element = ContentElement::factory()->for($content)->create();
        $definition = new FixtureModuleDefinition(
            elements: fn (array $parameters): array => [
                new ModuleElementBlueprint(
                    elementType: ContentElementType::Text,
                    positionX: 0,
                    positionY: 0,
                    width: 8,
                    height: 8,
                    data: ['align' => 'justify'],
                ),
            ],
        );

        try {
            $this->syncer($definition)->sync($content, 'fixture-text', []);
            $this->fail('Invalid generated elements should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('invalid data', $exception->getMessage());
        }

        $content->refresh();

        $this->assertSame(ContentType::Weather, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertModelExists($element);
    }

    #[Test]
    public function sync_rejects_an_unknown_generated_element_type_without_changing_the_content(): void
    {
        $content = Content::factory()->create([
            'content_type' => ContentType::Weather,
        ]);
        $element = ContentElement::factory()->for($content)->create();
        $definition = new FixtureModuleDefinition(
            elements: fn (array $parameters): array => [
                new ModuleElementBlueprint(
                    elementType: 'sparkle',
                    positionX: 0,
                    positionY: 0,
                    width: 8,
                    height: 8,
                ),
            ],
        );

        try {
            $this->syncer($definition)->sync($content, 'fixture-text', []);
            $this->fail('An unknown generated element type should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'Module [fixture-text] generated unknown element type [sparkle].',
                $exception->getMessage(),
            );
        }

        $content->refresh();

        $this->assertSame(ContentType::Weather, $content->content_type);
        $this->assertNull($content->settings);
        $this->assertModelExists($element);
    }

    #[Test]
    public function malformed_settings_do_not_expose_a_module(): void
    {
        $content = Content::factory()->create([
            'settings' => ['parameters' => ['message' => 'Salon']],
        ]);

        $this->assertNull($content->fresh()->moduleSettings());
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }

    private function syncer(ModuleDefinition $definition = new FixtureModuleDefinition): ContentModuleSync
    {
        $registry = new ModuleRegistry;
        $registry->register($definition);

        return new ContentModuleSync($registry, app(ContentElementRegistry::class));
    }
}
