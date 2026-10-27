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
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\ContentModuleSync;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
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
    public function the_list_previews_each_content_and_filters_by_module(): void
    {
        $text = app(ContentModuleSync::class)->sync(Content::factory()->create(['name' => 'Accueil']), 'text', ['message' => 'BONJOUR']);
        $clock = app(ContentModuleSync::class)->sync(Content::factory()->create(['name' => 'Heure']), ContentType::Datetime, []);

        $this->actingAs(User::factory()->create());

        Livewire::test(ListContents::class)
            ->assertSeeHtml('viewBox="0 0 64 32"')
            ->filterTable('module', 'text')
            ->assertCanSeeTableRecords([$text])
            ->assertCanNotSeeTableRecords([$clock]);
    }

    #[Test]
    public function a_required_module_choice_cannot_be_emptied(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateContent::class)
            ->assertFormFieldExists('parameters.display', fn (Select $field): bool => $field->isRequired() && ! $field->canSelectPlaceholder());
    }

    #[Test]
    public function create_form_rejects_free_elements(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Météo Troyes',
                'preset' => ContentModuleFormState::Free,
                'content_type' => ContentType::Weather,
                'description' => 'Affichage météo',
                'enabled' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['preset']);

        $this->assertDatabaseCount('contents', 0);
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

    #[Test]
    public function create_page_shows_presets_and_the_panel_preview(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->assertSee('Horloge')
            ->assertSee('Météo')
            ->assertDontSee('Météo détaillée')
            ->assertDontSee('Météo compacte')
            ->assertDontSee('Éléments libres')
            ->assertDontSee('Personnaliser un module')
            ->assertSee('Date / heure — aperçu au format 64×32.')
            ->assertSeeHtml('module-preview module-preview--divided')
            ->assertSeeHtml('viewBox="0 0 64 32"')
            ->assertFormFieldExists('parameters.display')
            ->assertFormFieldDoesNotExist('parameters.city');
    }

    #[Test]
    public function module_parameters_and_preview_follow_the_selected_preset(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->fillForm([
                'preset' => 'weather',
                'parameters' => [
                    'color' => '#FF0000',
                ],
            ])
            ->assertFormFieldExists('parameters.city')
            ->assertFormFieldDoesNotExist('parameters.display')
            ->assertSee('Météo — aperçu au format 64×32.')
            ->assertSeeHtml('fill="#FF0000"');
    }

    #[Test]
    public function weather_preset_saves_without_a_layout_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Météo du jour',
                'preset' => 'weather',
                'enabled' => true,
            ])
            ->assertFormFieldExists('parameters.city')
            ->assertFormFieldExists('parameters.show_humidity')
            ->assertFormFieldDoesNotExist('parameters.layout')
            ->call('create')
            ->assertHasNoFormErrors();

        $content = Content::query()->where('name', 'Météo du jour')->first();

        $this->assertNotNull($content);
        $this->assertArrayNotHasKey('layout', $content->moduleSettings()?->parameters ?? []);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->assertFormSet([
                'preset' => 'weather',
            ])
            ->assertDontSee('Personnaliser un module')
            ->assertDontSee('Éléments libres');
    }

    #[Test]
    public function authenticated_user_can_create_a_content_from_a_preset(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Horloge accueil',
                'preset' => 'clock',
                'enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $content = Content::query()->where('name', 'Horloge accueil')->first();

        $this->assertNotNull($content);
        $this->assertSame(ContentType::Datetime, $content->content_type);
        $this->assertSame(ContentType::Datetime, $content->moduleSettings()?->module);
        $this->assertSame('time', $content->moduleSettings()?->parameters['display']);
        $this->assertSame('datetime.time', $content->elements()->sole()->data['source']);
    }

    #[Test]
    public function module_form_rejects_a_parameter_the_module_does_not_allow(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Météo',
                'preset' => 'weather',
                'parameters' => [
                    'city' => str_repeat('A', 17),
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['parameters.city']);

        $this->assertDatabaseCount('contents', 0);
    }

    #[Test]
    public function authenticated_user_can_update_a_module_content_from_its_parameters(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create(['name' => 'Météo']);
        app(ContentModuleSync::class)->sync($content, ContentType::Weather, [
            'city' => 'TROYES',
        ]);

        $this->actingAs($user);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->assertFormFieldExists('parameters.city')
            ->assertFormFieldDoesNotExist('content_type')
            ->fillForm([
                'parameters' => [
                    'city' => 'NANTES',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $content->refresh()->load('elements');

        $this->assertSame('NANTES', $content->moduleSettings()?->parameters['city']);
        $this->assertTrue($content->elements->contains(
            fn (ContentElement $element): bool => ($element->data['text'] ?? null) === 'NANTES',
        ));
    }

    #[Test]
    public function module_content_hides_the_element_editor(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();
        app(ContentModuleSync::class)->sync($content, ContentType::Weather, []);

        $this->actingAs($user);

        $managers = Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->instance()
            ->getRelationManagers();

        $this->assertNotContains(ContentElementsRelationManager::class, array_values($managers));
    }

    #[Test]
    public function edit_page_hides_free_elements_when_the_content_has_no_module(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create();

        $this->actingAs($user);

        $managers = Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->instance()
            ->getRelationManagers();

        $this->assertNotContains(ContentElementsRelationManager::class, array_values($managers));
    }

    #[Test]
    public function content_view_shows_the_panel_for_a_module(): void
    {
        $this->fakeOpenWeather();

        $user = User::factory()->create();
        $content = Content::factory()->create(['name' => 'Météo du jour']);
        app(ContentModuleSync::class)->sync($content, ContentType::Weather, [
            'city' => 'TROYES',
        ]);

        $this->actingAs($user);

        Livewire::test(ViewContent::class, ['record' => $content->getRouteKey()])
            ->assertSee('Météo')
            ->assertSee('TROYES')
            ->assertSee('Créé le')
            ->assertSee('Modifié le')
            ->assertSee('Ville : TROYES')
            ->assertDontSee('Ville : TROYES ·')
            ->assertSee('Aperçu au format 64×32.')
            ->assertSeeHtml('<rect x="14" y="7" width="1" height="1" fill="#FFFFFF"/>')
            ->assertDontSee('Éléments graphiques')
            ->assertDontSeeHtml('module-preview module-preview--divided');
    }
}
