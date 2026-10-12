<?php

namespace Tests\Feature;

use App\Filament\Pages\CompositionEditor;
use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Models\Composition;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayStream;
use App\Models\User;
use App\Support\Composition\CompositionRenderer;
use App\Support\Composition\DisplaySizes;
use App\Support\Display\DynamicDisplayRefresh;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CompositionEditorTest extends TestCase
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
    public function the_editor_page_renders(): void
    {
        $this->get('/admin/composition')->assertOk()->assertSee('Éditeur de composition');
    }

    #[Test]
    public function a_rectangle_is_drawn_at_its_relative_position(): void
    {
        $buffer = app(CompositionRenderer::class)->render([
            ['kind' => 'rectangle', 'x' => 0.25, 'y' => 0.5, 'w' => 0.25, 'h' => 0.25, 'color' => '#FF0000'],
        ], 64, 32);

        $this->assertSame('#FF0000', $buffer->get(16, 16));
        $this->assertSame('#FF0000', $buffer->get(31, 23));
        $this->assertNull($buffer->get(15, 16));
        $this->assertNull($buffer->get(32, 16));
        $this->assertNull($buffer->get(16, 24));
    }

    #[Test]
    public function a_color_can_carry_an_alpha_that_dims_it_on_the_panel(): void
    {
        $renderer = app(CompositionRenderer::class);
        $widgets = [['kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#FF000080']];

        $this->assertSame('#FF000080', $renderer->normalize($widgets)[0]['color']);
        $this->assertSame('#800000', $renderer->render($widgets, 64, 32)->get(1, 1));
    }

    #[Test]
    public function the_same_layout_scales_to_a_larger_display(): void
    {
        $buffer = app(CompositionRenderer::class)->render([
            ['kind' => 'rectangle', 'x' => 0.25, 'y' => 0.5, 'w' => 0.25, 'h' => 0.25, 'color' => '#FF0000'],
        ], 128, 64);

        $this->assertSame(128, $buffer->width);
        $this->assertSame('#FF0000', $buffer->get(32, 32));
        $this->assertSame('#FF0000', $buffer->get(63, 47));
        $this->assertNull($buffer->get(64, 32));
    }

    #[Test]
    public function text_stays_inside_its_rectangle_and_later_widgets_cover_earlier_ones(): void
    {
        $buffer = app(CompositionRenderer::class)->render([
            ['kind' => 'text', 'text' => 'HELLO', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.25, 'color' => '#00FF00'],
            ['kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.1, 'h' => 0.25, 'color' => '#0000FF'],
        ], 64, 32);

        $this->assertSame('#0000FF', $buffer->get(0, 0));

        foreach ($buffer->litPixels() as [$x, $y]) {
            $this->assertLessThan(32, $x);
            $this->assertLessThan(8, $y);
        }

        $this->assertNotEmpty(array_filter($buffer->litPixels(), fn (array $p): bool => $p[2] === '#00FF00'));
    }

    #[Test]
    public function a_module_is_centered_in_a_larger_rectangle(): void
    {
        $renderer = app(CompositionRenderer::class);
        $natural = $renderer->moduleSize('text');
        $buffer = $renderer->render([
            ['kind' => 'module', 'module' => 'text', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
        ], 64, 32);

        $lit = $buffer->litPixels();
        $this->assertNotEmpty($lit);

        $xs = array_column($lit, 0);
        $ys = array_column($lit, 1);

        $this->assertEqualsWithDelta((64 - ($natural['w'])) / 2, min($xs), 1);
        $this->assertEqualsWithDelta((32 - $natural['h']) / 2, min($ys), 1);
        $this->assertSame($natural['w'], max($xs) - min($xs) + 1);
    }

    #[Test]
    public function the_default_size_of_a_module_frames_its_content(): void
    {
        $size = app(CompositionRenderer::class)->moduleSize('datetime');

        $this->assertGreaterThan(0, $size['w']);
        $this->assertLessThan(64, $size['w'] + 1);
        $this->assertLessThanOrEqual(32, $size['h']);
    }

    #[Test]
    public function a_text_shrinks_to_stay_inside_its_rectangle(): void
    {
        $elements = app(CompositionRenderer::class)->elements([
            ['kind' => 'text', 'text' => 'ABCDEFGH', 'size' => 24, 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1],
        ], 64, 32);

        $this->assertSame(8, $elements[0]->data['size']);

        $elements = app(CompositionRenderer::class)->elements([
            ['kind' => 'text', 'text' => 'AB', 'size' => 24, 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
        ], 64, 32);

        $this->assertSame(24, $elements[0]->data['size']);
    }

    #[Test]
    public function invalid_widgets_are_dropped_and_values_clamped(): void
    {
        $widgets = app(CompositionRenderer::class)->normalize([
            ['kind' => 'nope'],
            ['kind' => 'module', 'module' => 'unknown'],
            'garbage',
            ['kind' => 'rectangle', 'x' => 2, 'y' => -1, 'w' => 5, 'h' => 5, 'color' => 'red'],
        ]);

        $this->assertCount(1, $widgets);
        $this->assertSame(0.99, $widgets[0]['x']);
        $this->assertSame(0.0, $widgets[0]['y']);
        $this->assertSame('#FFFFFF', $widgets[0]['color']);
        $this->assertLessThanOrEqual(1.0, $widgets[0]['x'] + $widgets[0]['w']);
    }

    #[Test]
    public function the_page_previews_saves_and_reloads_a_composition(): void
    {
        $widgets = [['id' => 'a', 'kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#FF0000']];

        $page = Livewire::test(CompositionEditor::class)->instance();
        $this->assertStringContainsString('#FF0000', $page->preview($widgets, 64, 32));

        $id = $page->save(null, 'Accueil', 64, 32, $widgets);
        $stored = Composition::findOrFail($id);

        $this->assertSame('Accueil', $stored->name);
        $this->assertSame($this->user->id, $stored->user_id);
        $this->assertSame('rectangle', $stored->widgets[0]['kind']);

        $this->get('/admin/composition?composition='.$id)->assertOk()->assertSee('Accueil');
    }

    #[Test]
    public function another_users_composition_cannot_be_overwritten(): void
    {
        $other = Composition::create(['user_id' => User::factory()->create()->id, 'name' => 'Autre', 'widgets' => []]);

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(CompositionEditor::class)->instance()->save($other->id, 'Piraté', 64, 32, []);
    }

    #[Test]
    public function deleting_a_composition_names_the_contents_built_from_it(): void
    {
        $composition = Composition::create(['user_id' => $this->user->id, 'name' => 'Accueil', 'widgets' => []]);
        app(ContentModuleSync::class)->sync(Content::factory()->create(['name' => 'Vitrine du hall']), 'composition', ['composition_id' => $composition->id]);

        Livewire::withQueryParams(['composition' => $composition->id])
            ->test(CompositionEditor::class)
            ->mountAction('delete')
            ->assertMountedActionModalSee('1 contenu utilise cette composition : Vitrine du hall.')
            ->callMountedAction()
            ->assertRedirect(CompositionEditor::getUrl());

        $this->assertModelMissing($composition);
    }

    #[Test]
    public function the_delete_action_appears_once_a_new_composition_is_saved(): void
    {
        $page = Livewire::test(CompositionEditor::class)->assertActionHidden('delete');

        $page->call('save', null, 'Nouvelle', 64, 32, [])->assertActionVisible('delete');
    }

    #[Test]
    public function another_users_composition_cannot_be_deleted(): void
    {
        $other = Composition::create(['user_id' => User::factory()->create()->id, 'name' => 'Autre', 'widgets' => []]);

        Livewire::withQueryParams(['composition' => $other->id])
            ->test(CompositionEditor::class)
            ->assertActionHidden('delete');

        $this->assertModelExists($other);
    }

    #[Test]
    public function compositions_are_listed_and_viewable_by_every_user(): void
    {
        $other = User::factory()->create();
        $composition = Composition::create([
            'user_id' => $other->id,
            'name' => 'Vitrine',
            'widgets' => [['id' => 'a', 'kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#FF0000']],
        ]);

        $this->get('/admin/compositions')->assertOk()->assertSee('Vitrine');
        $this->get('/admin/compositions/'.$composition->id)->assertOk()->assertSee('Vitrine')->assertSee('#FF0000');
    }

    #[Test]
    public function a_composition_becomes_a_content_that_follows_later_edits(): void
    {
        $composition = Composition::create([
            'user_id' => $this->user->id,
            'name' => 'Ma compo',
            'widgets' => [['id' => 'a', 'kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#FF0000']],
        ]);
        $content = Content::factory()->create();

        $synced = app(ContentModuleSync::class)->sync($content, 'composition', ['composition_id' => $composition->id]);

        $this->assertSame('#FF0000', app(PanelPreview::class)->renderContent($synced)->get(1, 1));

        $composition->update(['widgets' => [['id' => 'a', 'kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#00FF00']]]);

        $this->assertSame('#00FF00', app(PanelPreview::class)->renderContent($content->fresh())->get(1, 1));
    }

    #[Test]
    public function saving_a_text_in_lowercase_refreshes_the_displays_showing_it(): void
    {
        $text = fn (string $value): array => [['id' => 'a', 'kind' => 'text', 'text' => $value, 'size' => 8, 'align' => 'left', 'color' => '#FFFFFF', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]];
        $page = Livewire::test(CompositionEditor::class)->instance();
        $id = $page->save(null, 'Texte', 64, 32, $text('A'));
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'composition', ['composition_id' => $id]);
        $display = Display::factory()->create();
        DisplayStream::query()->create(['display_id' => $display->id, 'content_id' => $content->id, 'needs_refresh' => false]);

        $before = app(PanelPreview::class)->renderContent($content->fresh())->litPixels();

        $page->save($id, 'Texte', 64, 32, $text('a'));

        $this->assertTrue(DisplayStream::query()->where('display_id', $display->id)->first()->needs_refresh);
        $after = app(PanelPreview::class)->renderContent($content->fresh())->litPixels();
        $this->assertNotEmpty($before);
        $this->assertNotEmpty($after);
        $this->assertNotSame($before, $after);
    }

    #[Test]
    public function the_composition_module_needs_an_existing_composition(): void
    {
        $this->expectException(ValidationException::class);

        app(ContentModuleSync::class)->sync(Content::factory()->create(), 'composition', ['composition_id' => 999]);
    }

    #[Test]
    public function a_composition_refreshes_as_often_as_its_clock(): void
    {
        $composition = Composition::create([
            'user_id' => $this->user->id,
            'name' => 'Horloge',
            'widgets' => [['id' => 'a', 'kind' => 'module', 'module' => 'datetime', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]],
        ]);
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'composition', ['composition_id' => $composition->id]);

        $this->assertSame(1, app(DynamicDisplayRefresh::class)->intervalSeconds($content));
    }

    #[Test]
    public function a_content_can_be_created_from_a_chosen_composition(): void
    {
        $composition = Composition::create([
            'user_id' => $this->user->id,
            'name' => 'Ma compo',
            'widgets' => [['id' => 'a', 'kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#FF0000']],
        ]);

        Livewire::test(CreateContent::class)
            ->fillForm(['name' => 'Vitrine', 'preset' => 'composition', 'enabled' => true])
            ->assertFormFieldExists('parameters.composition_id')
            ->assertSee('Créer une composition')
            ->fillForm(['parameters' => ['composition_id' => $composition->id]])
            ->call('create')
            ->assertHasNoFormErrors();

        $content = Content::where('name', 'Vitrine')->firstOrFail();

        $this->assertSame('composition', $content->moduleSettings()->module);
        $this->assertSame('#FF0000', app(PanelPreview::class)->renderContent($content)->get(1, 1));
    }

    #[Test]
    public function the_editor_is_not_in_the_menu_but_the_list_leads_to_it(): void
    {
        $this->assertFalse(CompositionEditor::shouldRegisterNavigation());
        $this->get('/admin/compositions')->assertOk()->assertSee(CompositionEditor::getUrl());
    }

    #[Test]
    public function a_module_keeps_its_standard_size_as_its_minimum(): void
    {
        $renderer = app(CompositionRenderer::class);
        $size = $renderer->moduleSize('datetime');

        $this->assertSame($size['w'], $size['minW']);
        $this->assertSame($size['h'], $size['minH']);

        $lit = $renderer->render([
            ['kind' => 'module', 'module' => 'datetime', 'x' => 0.4, 'y' => 0.4, 'w' => 0.05, 'h' => 0.05],
        ], 64, 32)->litPixels();

        $this->assertSame($size['w'], max(array_column($lit, 0)) - min(array_column($lit, 0)) + 1);
        $this->assertSame($size['h'], max(array_column($lit, 1)) - min(array_column($lit, 1)) + 1);
    }

    #[Test]
    public function a_text_rectangle_grows_to_keep_the_text_readable(): void
    {
        $elements = app(CompositionRenderer::class)->elements([
            ['kind' => 'text', 'text' => 'ABCDEF', 'size' => 8, 'x' => 0.4, 'y' => 0.4, 'w' => 0.05, 'h' => 0.05],
        ], 64, 32);

        $this->assertSame(8, $elements[0]->data['size']);
        $this->assertGreaterThanOrEqual(36, $elements[0]->width);
    }

    #[Test]
    public function only_the_sizes_of_existing_displays_are_offered(): void
    {
        $this->assertSame([['label' => '64 × 32', 'width' => 64, 'height' => 32]], app(DisplaySizes::class)->available());

        Display::factory()->create(['user_id' => $this->user->id, 'name' => 'Salon', 'width' => 128, 'height' => 64]);
        Display::factory()->create(['user_id' => $this->user->id, 'name' => 'Cuisine', 'width' => 128, 'height' => 64]);
        Display::factory()->create(['user_id' => User::factory()->create()->id, 'width' => 96, 'height' => 48]);

        $sizes = app(DisplaySizes::class)->available();

        // Every display is shared between users: both sizes exist.
        $this->assertCount(2, $sizes);
        $this->assertSame(96, $sizes[0]['width']);
        $this->assertSame(128, $sizes[1]['width']);
        $this->assertStringContainsString('Salon', $sizes[1]['label']);
    }

    #[Test]
    public function a_module_widget_uses_its_own_settings(): void
    {
        $renderer = app(CompositionRenderer::class);

        $default = $renderer->moduleSize('text');
        $custom = $renderer->moduleSize('text', ['message' => 'AB', 'color' => '#FF0000']);

        $this->assertLessThan($default['w'], $custom['w']);

        $buffer = $renderer->render([
            ['kind' => 'module', 'module' => 'text', 'params' => ['message' => 'AB', 'color' => '#FF0000'], 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
        ], 64, 32);

        $this->assertContains('#FF0000', array_column($buffer->litPixels(), 2));
    }

    #[Test]
    public function invalid_module_settings_fall_back_to_the_defaults(): void
    {
        $params = app(CompositionRenderer::class)->moduleParameters('text', ['color' => 'not a color', 'message' => 'OK', 'unknown' => 1]);

        $this->assertSame('#FFFFFF', $params['color']);
        $this->assertSame('OK', $params['message']);
        $this->assertArrayNotHasKey('unknown', $params);
    }

    #[Test]
    public function the_editor_offers_the_editable_settings_of_each_module(): void
    {
        $this->get('/admin/composition')->assertOk()->assertSee('Réglages du module');
    }
}
