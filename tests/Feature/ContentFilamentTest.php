<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Filament\Resources\Contents\Pages\EditContent;
use App\Filament\Resources\Contents\Pages\ListContents;
use App\Filament\Resources\Contents\Pages\ViewContent;
use App\Filament\Resources\Contents\RelationManagers\ContentElementsRelationManager;
use App\Models\Content;
use App\Models\User;
use App\Support\ContentElementType;
use App\Support\ContentType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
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
                'data' => ['text' => '18°C'],
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('content_elements', [
            'content_id' => $content->id,
            'element_type' => ContentElementType::Text,
        ]);
    }
}
