<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Filament\Resources\Contents\Pages\EditContent;
use App\Filament\Resources\Contents\Pages\ListContents;
use App\Filament\Resources\Contents\Pages\ViewContent;
use App\Filament\Resources\Contents\RelationManagers\ContentElementsRelationManager;
use App\Models\Content;
use App\Models\ContentElement;
use App\Models\User;
use App\Support\ContentElementType;
use App\Support\ContentType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentFilamentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function authenticated_user_can_list_contents(): void
    {
        $user = User::factory()->create();
        Content::factory()->create(['name' => 'Météo du jour']);

        $this->actingAs($user);

        Livewire::test(ListContents::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords(Content::all());
    }

    #[Test]
    public function authenticated_user_can_create_a_content(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Météo Reims',
                'content_type' => ContentType::Weather,
                'description' => 'Affichage météo',
                'enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('contents', [
            'name' => 'Météo Reims',
            'content_type' => ContentType::Weather,
            'enabled' => 1,
        ]);
    }

    #[Test]
    public function authenticated_user_can_update_a_content(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->fillForm([
                'name' => 'Contenu renommé',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('contents', [
            'id' => $content->id,
            'name' => 'Contenu renommé',
        ]);
    }

    #[Test]
    public function authenticated_user_can_view_a_content(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(ViewContent::class, ['record' => $content->getRouteKey()])
            ->assertSuccessful();
    }

    #[Test]
    public function authenticated_user_can_delete_a_content(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertDatabaseMissing('contents', ['id' => $content->id]);
    }

    #[Test]
    public function authenticated_user_can_manage_content_elements_via_relation_manager(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(ContentElementsRelationManager::class, [
            'ownerRecord' => $content,
            'pageClass' => EditContent::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'element_type' => ContentElementType::Text,
                'position_x' => 0,
                'position_y' => 0,
                'width' => 10,
                'height' => 8,
                'sort_order' => 0,
                'data' => [
                    'text' => '18°C',
                    'align' => 'center',
                ],
            ])
            ->assertHasNoTableActionErrors();

        $element = ContentElement::query()->where('content_id', $content->id)->sole();

        $this->assertSame(ContentElementType::Text, $element->element_type);
        $this->assertSame('18°C', $element->data['text']);
        $this->assertSame('center', $element->data['align']);
    }

    #[Test]
    public function content_element_form_fields_follow_the_selected_type(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(ContentElementsRelationManager::class, [
            'ownerRecord' => $content,
            'pageClass' => EditContent::class,
        ])
            ->mountTableAction(CreateAction::class)
            ->setTableActionData([
                'element_type' => ContentElementType::Text,
            ])
            ->assertSchemaComponentExists('data.text')
            ->assertSchemaComponentDoesNotExist('data.filled')
            ->setTableActionData([
                'element_type' => ContentElementType::Rectangle,
            ])
            ->assertSchemaComponentExists('data.filled')
            ->assertSchemaComponentDoesNotExist('data.text')
            ->setTableActionData([
                'element_type' => ContentElementType::Group,
            ])
            ->assertSchemaComponentExists('data.children')
            ->assertSchemaComponentDoesNotExist('data.filled');
    }

    #[Test]
    public function content_element_form_rejects_data_that_violates_the_type_definition(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(ContentElementsRelationManager::class, [
            'ownerRecord' => $content,
            'pageClass' => EditContent::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'element_type' => ContentElementType::Text,
                'position_x' => 0,
                'position_y' => 0,
                'width' => 10,
                'height' => 8,
                'sort_order' => 0,
                'data' => [
                    'text' => '18°C',
                    'align' => 'justify',
                ],
            ])
            ->assertHasTableActionErrors(['data.align']);

        $this->assertDatabaseCount('content_elements', 0);
    }

    #[Test]
    public function content_element_form_requires_an_icon_name(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(ContentElementsRelationManager::class, [
            'ownerRecord' => $content,
            'pageClass' => EditContent::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'element_type' => ContentElementType::Icon,
                'position_x' => 0,
                'position_y' => 0,
                'width' => 8,
                'height' => 8,
                'sort_order' => 0,
                'data' => [
                    'size' => 8,
                ],
            ])
            ->assertHasTableActionErrors(['data.icon']);

        $this->assertDatabaseCount('content_elements', 0);
    }

    #[Test]
    public function content_element_form_loads_the_stored_data(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();
        $element = ContentElement::factory()->for($content)->create([
            'element_type' => ContentElementType::Text,
            'data' => [
                'text' => 'Bonjour',
                'align' => 'right',
            ],
        ]);

        $this->actingAs($user);

        Livewire::test(ContentElementsRelationManager::class, [
            'ownerRecord' => $content,
            'pageClass' => EditContent::class,
        ])
            ->mountTableAction(EditAction::class, $element)
            ->assertSchemaStateSet([
                'data.text' => 'Bonjour',
                'data.align' => 'right',
            ]);
    }

    #[Test]
    public function content_element_form_stores_rectangle_data(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        Livewire::test(ContentElementsRelationManager::class, [
            'ownerRecord' => $content,
            'pageClass' => EditContent::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'element_type' => ContentElementType::Rectangle,
                'position_x' => 1,
                'position_y' => 2,
                'width' => 12,
                'height' => 6,
                'sort_order' => 1,
                'data' => [
                    'color' => '#FF0000',
                    'filled' => false,
                    'thickness' => 2,
                ],
            ])
            ->assertHasNoTableActionErrors();

        $rectangle = ContentElement::query()->where('content_id', $content->id)->sole();

        $this->assertSame('#FF0000', $rectangle->data['color']);
        $this->assertFalse($rectangle->data['filled']);
        $this->assertSame(2, $rectangle->data['thickness']);
    }
}
