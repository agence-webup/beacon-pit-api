<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Filament\Resources\PixelArts\Pages\CreatePixelArt;
use App\Filament\Resources\PixelArts\Pages\EditPixelArt;
use App\Filament\Resources\PixelArts\Pages\ListPixelArts;
use App\Filament\Resources\PixelArts\Pages\ViewPixelArt;
use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Filament\Resources\PixelArts\Tables\PixelArtsTable;
use App\Models\Content;
use App\Models\PixelArt;
use App\Models\User;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PixelArtEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    #[Test]
    public function the_pages_render(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin($this->user)->create();

        $this->get('/admin/pixel-arts')->assertOk();
        $this->get('/admin/pixel-arts/create')->assertOk()->assertSee('Pipette');
        $this->get("/admin/pixel-arts/{$drawing->id}")->assertOk();
        $this->get("/admin/pixel-arts/{$drawing->id}/edit")->assertOk();
    }

    #[Test]
    public function the_list_defaults_to_admin_drawings_and_can_show_the_website_ones(): void
    {
        $website = PixelArt::factory()->create();
        $admin = PixelArt::factory()->drawnInAdmin()->create();

        Livewire::test(ListPixelArts::class)
            ->assertCanSeeTableRecords([$admin])
            ->assertCanNotSeeTableRecords([$website])
            ->removeTableFilter('source')
            ->assertCanSeeTableRecords([$website, $admin])
            ->filterTable('source', PixelArt::SourceWebsite)
            ->assertCanSeeTableRecords([$website])
            ->assertCanNotSeeTableRecords([$admin]);
    }

    #[Test]
    public function a_drawing_is_created_in_the_admin_with_its_author(): void
    {
        Livewire::test(CreatePixelArt::class)
            ->fillForm([
                'name' => 'Soleil',
                'pixels' => [[5, 5, '#ffcc00'], [5, 5, '#FF0000'], [99, 1, '#FFFFFF']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $drawing = PixelArt::query()->sole();

        $this->assertSame(PixelArt::SourceAdmin, $drawing->source);
        $this->assertSame($this->user->id, $drawing->user_id);
        $this->assertSame('Soleil', $drawing->name);
        $this->assertSame([[5, 5, '#FF0000']], $drawing->pixels);
    }

    #[Test]
    public function a_drawing_needs_a_name_and_well_formed_cells(): void
    {
        Livewire::test(CreatePixelArt::class)
            ->fillForm(['name' => '', 'pixels' => []])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required'])
            ->assertSee('Donnez un nom au dessin.');

        Livewire::test(CreatePixelArt::class)
            ->fillForm(['name' => 'Cassé', 'pixels' => ['nope']])
            ->call('create')
            ->assertHasFormErrors(['pixels']);

        $this->assertSame(0, PixelArt::query()->count());
    }

    #[Test]
    public function the_author_edits_their_drawing(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin($this->user)->create();

        Livewire::test(EditPixelArt::class, ['record' => $drawing->getRouteKey()])
            ->fillForm(['name' => 'Renommé', 'pixels' => [[1, 2, '#00FF00']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $drawing->refresh();

        $this->assertSame('Renommé', $drawing->name);
        $this->assertSame([[1, 2, '#00FF00']], $drawing->pixels);
        $this->assertSame($this->user->id, $drawing->user_id);
    }

    #[Test]
    public function another_user_cannot_edit_or_delete_a_drawing_but_an_administrator_can(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin()->create();

        $this->assertFalse($this->user->can('update', $drawing));
        $this->assertFalse($this->user->can('delete', $drawing));
        Livewire::test(EditPixelArt::class, ['record' => $drawing->getRouteKey()])->assertForbidden();

        $administrator = User::factory()->create(['is_admin' => true]);

        $this->assertTrue($administrator->can('update', $drawing));
        $this->assertTrue($administrator->can('delete', $drawing));
    }

    #[Test]
    public function a_website_drawing_is_never_edited_or_deleted(): void
    {
        $drawing = PixelArt::factory()->create();
        $administrator = User::factory()->create(['is_admin' => true]);

        foreach ([$this->user, $administrator] as $user) {
            $this->assertFalse($user->can('update', $drawing));
            $this->assertFalse($user->can('delete', $drawing));
        }

        Livewire::test(EditPixelArt::class, ['record' => $drawing->getRouteKey()])->assertForbidden();
        Livewire::test(ViewPixelArt::class, ['record' => $drawing->getRouteKey()])->assertSuccessful();
    }

    #[Test]
    public function a_website_drawing_is_duplicated_into_an_editable_admin_drawing(): void
    {
        $website = PixelArt::factory()->create(['pixels' => [[4, 4, '#0000FF']]]);

        Livewire::test(ViewPixelArt::class, ['record' => $website->getRouteKey()])
            ->assertActionHasUrl('duplicate', PixelArtResource::getUrl('create', ['duplicate' => $website->id]));

        $this->assertSame(0, PixelArt::query()->where('source', PixelArt::SourceAdmin)->count());

        Livewire::withQueryParams(['duplicate' => $website->id])
            ->test(CreatePixelArt::class)
            ->assertSchemaStateSet(['name' => 'Copie du dessin du site', 'pixels' => [[4, 4, '#0000FF']]])
            ->call('create')
            ->assertHasNoFormErrors();

        $copy = PixelArt::query()->where('source', PixelArt::SourceAdmin)->sole();

        $this->assertSame([[4, 4, '#0000FF']], $copy->pixels);
        $this->assertSame($this->user->id, $copy->user_id);
        $this->assertTrue($this->user->can('update', $copy));
        $this->assertSame([[4, 4, '#0000FF']], $website->fresh()->pixels);
        $this->assertSame(PixelArt::SourceWebsite, $website->fresh()->source);
    }

    #[Test]
    public function deleting_a_drawing_warns_about_the_contents_showing_it(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin($this->user)->create();

        $this->assertStringContainsString('Aucun contenu', PixelArtsTable::deletionWarning($drawing));

        $content = Content::factory()->create(['name' => 'Hall', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($content, 'pixel-art', ['source' => (string) $drawing->id]);

        $this->assertStringContainsString('Hall', PixelArtsTable::deletionWarning($drawing));

        Livewire::test(EditPixelArt::class, ['record' => $drawing->getRouteKey()])
            ->callAction('delete')
            ->assertRedirect(PixelArtResource::getUrl('index'));

        $this->assertModelMissing($drawing);
    }

    #[Test]
    public function a_content_can_be_made_from_an_admin_drawing(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin($this->user)->create(['name' => 'Soleil', 'pixels' => [[2, 3, '#ABCDEF']]]);
        PixelArt::factory()->create();

        Livewire::test(CreateContent::class)
            ->fillForm(['name' => 'Hall', 'preset' => 'latest-pixel-art', 'enabled' => true])
            ->assertFormFieldExists('parameters.source', fn (Select $field): bool => $field->getOptions() === ['latest' => 'Dernier dessin du site', $drawing->id => 'Soleil'])
            ->fillForm(['parameters' => ['source' => (string) $drawing->id]])
            ->call('create')
            ->assertHasNoFormErrors();

        $content = Content::query()->where('name', 'Hall')->sole();

        $this->assertSame([[2, 3, '#ABCDEF']], app(PanelPreview::class)->renderContent($content)->litPixels());
    }
}
