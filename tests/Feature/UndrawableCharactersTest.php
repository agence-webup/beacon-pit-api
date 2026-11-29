<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\EditContent;
use App\Models\Content;
use App\Models\User;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The editor of a text drawn on the panel says which of the typed characters the panel cannot draw.
 */
class UndrawableCharactersTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_editor_names_the_characters_the_panel_cannot_draw(): void
    {
        $this->actingAs(User::factory()->create());
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'text', ['message' => 'BONJOUR']);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->fillForm(['parameters' => ['message' => ['fr' => 'A{B|C']]])
            ->assertSee('Ces caractères ne s’affichent pas sur le panneau : { |.');
    }

    #[Test]
    public function the_editor_says_nothing_about_a_text_the_panel_can_draw(): void
    {
        $this->actingAs(User::factory()->create());
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'text', ['message' => 'BONJOUR']);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->fillForm(['parameters' => ['message' => ['fr' => '« Incendie à l’étage ! »']]])
            ->assertDontSee('ne s’affichent pas sur le panneau');
    }
}
