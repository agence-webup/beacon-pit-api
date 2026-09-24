<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\ContentType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function contents_table_is_created_by_migrations(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('contents'),
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('content_elements'),
        );
    }

    #[Test]
    public function content_can_be_created_with_known_type(): void
    {
        $content = Content::factory()->create([
            'name' => 'Météo Reims',
            'content_type' => ContentType::Weather,
        ]);

        $this->assertSame('Météo Reims', $content->name);
        $this->assertSame(ContentType::Weather, $content->content_type);
    }

    #[Test]
    public function content_enabled_defaults_to_true(): void
    {
        $content = Content::query()->create([
            'name' => 'Horloge',
            'content_type' => ContentType::Datetime,
        ]);

        $content->refresh();

        $this->assertTrue($content->enabled);
    }

    #[Test]
    public function content_has_many_elements(): void
    {
        $content = Content::factory()->create();
        ContentElement::factory()->count(2)->for($content)->create();

        $this->assertCount(2, $content->fresh()->elements);
    }

    #[Test]
    public function content_element_can_be_created_and_updated(): void
    {
        $content = Content::factory()->create();
        $element = ContentElement::factory()->for($content)->create([
            'element_type' => ContentElementType::Text,
            'data' => ['text' => '18°C'],
        ]);

        $element->update([
            'data' => ['text' => '19°C'],
            'position_x' => 4,
        ]);

        $this->assertSame(['text' => '19°C'], $element->fresh()->data);
        $this->assertSame(4, $element->fresh()->position_x);
    }

    #[Test]
    public function deleting_content_cascades_to_elements(): void
    {
        $content = Content::factory()->create();
        $element = ContentElement::factory()->for($content)->create();

        $content->delete();

        $this->assertDatabaseMissing('content_elements', ['id' => $element->id]);
    }
}
