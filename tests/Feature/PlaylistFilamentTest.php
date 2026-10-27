<?php

namespace Tests\Feature;

use App\Filament\Resources\Playlists\Pages\CreatePlaylist;
use App\Filament\Resources\Playlists\Pages\EditPlaylist;
use App\Filament\Resources\Playlists\Pages\ListPlaylists;
use App\Filament\Resources\Playlists\Pages\ViewPlaylist;
use App\Filament\Resources\Playlists\PlaylistResource;
use App\Filament\Resources\Playlists\RelationManagers\PlaylistItemsRelationManager;
use App\Models\Content;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlaylistFilamentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function authenticated_user_can_list_playlists(): void
    {
        $user = User::factory()->create();
        Playlist::factory()->create(['name' => 'Accueil']);

        $this->actingAs($user);

        Livewire::test(ListPlaylists::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords(Playlist::all());
    }

    #[Test]
    public function authenticated_user_can_create_a_playlist(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Livewire::test(CreatePlaylist::class);

        $playlist = Playlist::query()->sole();

        $component->assertRedirect(PlaylistResource::getUrl('edit', ['record' => $playlist]));

        Livewire::test(EditPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->assertSee('Contenus de la playlist')
            ->assertSee('Panneaux')
            ->fillForm([
                'name' => 'Rotation principale',
                'description' => 'Séquence du hall',
                'enabled' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('playlists', [
            'id' => $playlist->id,
            'name' => 'Rotation principale',
            'enabled' => 1,
        ]);
    }

    #[Test]
    public function authenticated_user_can_update_a_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();

        $this->actingAs($user);

        Livewire::test(EditPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->fillForm(['name' => 'Playlist renommée'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('playlists', [
            'id' => $playlist->id,
            'name' => 'Playlist renommée',
        ]);
    }

    #[Test]
    public function authenticated_user_can_view_a_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();

        $this->actingAs($user);

        Livewire::test(ViewPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->assertSuccessful();
    }

    #[Test]
    public function authenticated_user_can_delete_a_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();

        $this->actingAs($user);

        Livewire::test(EditPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertDatabaseMissing('playlists', ['id' => $playlist->id]);
    }

    #[Test]
    public function authenticated_user_can_manage_playlist_items_via_relation_manager(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();
        $content = Content::factory()->create(['name' => 'Météo']);

        $this->actingAs($user);

        Livewire::test(PlaylistItemsRelationManager::class, [
            'ownerRecord' => $playlist,
            'pageClass' => EditPlaylist::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'content_id' => $content->id,
                'order' => 1,
                'duration_seconds' => 20,
                'display_mode' => PlaylistDisplayMode::Slide,
                'direction' => null,
                'transition_duration_ms' => null,
                'enabled' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('playlist_items', [
            'playlist_id' => $playlist->id,
            'content_id' => $content->id,
            'order' => 1,
            'duration_seconds' => 20,
        ]);
    }

    #[Test]
    public function a_new_playlist_item_goes_after_the_others(): void
    {
        $playlist = Playlist::factory()->create();
        PlaylistItem::factory()->for($playlist)->for(Content::factory())->create(['order' => 4]);
        $content = Content::factory()->create();

        $this->actingAs(User::factory()->create());

        Livewire::test(PlaylistItemsRelationManager::class, [
            'ownerRecord' => $playlist,
            'pageClass' => EditPlaylist::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'content_id' => $content->id,
                'duration_seconds' => 10,
                'display_mode' => PlaylistDisplayMode::Static,
                'enabled' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('playlist_items', ['playlist_id' => $playlist->id, 'content_id' => $content->id, 'order' => 5]);
    }

    #[Test]
    public function playlist_view_shows_each_module_content_in_succession(): void
    {
        $user = User::factory()->create();
        $weather = Content::factory()->create(['name' => 'Météo']);
        app(ContentModuleSync::class)->sync($weather, ContentType::Weather, []);
        $playlist = Playlist::factory()->create();
        PlaylistItem::factory()->for($playlist)->for($weather)->create([
            'order' => 1,
            'duration_seconds' => 12,
            'display_mode' => PlaylistDisplayMode::Fade,
            'enabled' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ViewPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('Météo')
            ->assertSee('12 s')
            ->assertSee('Fondu')
            ->assertSee('Désactivé')
            ->assertSee('Créée le')
            ->assertSee('Modifiée le')
            ->assertDontSee('Dates')
            ->assertSeeHtml('viewBox="0 0 64 32"')
            ->assertSeeHtml('<rect x="4" y="14" width="1" height="1" fill="#FFFFFF"/>');
    }

    #[Test]
    public function playlist_view_states_when_the_sequence_is_empty(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();

        $this->actingAs($user);

        Livewire::test(ViewPlaylist::class, ['record' => $playlist->getRouteKey()])
            ->assertSee('Aucun contenu dans cette playlist.');
    }

    #[Test]
    public function authenticated_user_can_add_a_module_content_and_see_its_preview(): void
    {
        $this->fakeOpenWeather();

        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();
        $weather = Content::factory()->create(['name' => 'Météo']);
        app(ContentModuleSync::class)->sync($weather, ContentType::Weather, []);

        $this->actingAs($user);

        Livewire::test(PlaylistItemsRelationManager::class, [
            'ownerRecord' => $playlist,
            'pageClass' => EditPlaylist::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'content_id' => $weather->id,
                'order' => 1,
                'duration_seconds' => 15,
                'display_mode' => PlaylistDisplayMode::Slide,
                'direction' => PlaylistDirection::Left,
                'transition_duration_ms' => 500,
                'enabled' => true,
            ])
            ->assertHasNoTableActionErrors()
            ->assertSee('Météo')
            ->assertSee('15 s')
            ->assertSee('Glissement')
            ->assertSeeHtml('<rect x="14" y="7" width="1" height="1" fill="#FFFFFF"/>');

        $this->assertDatabaseHas('playlist_items', [
            'playlist_id' => $playlist->id,
            'content_id' => $weather->id,
            'order' => 1,
            'duration_seconds' => 15,
            'display_mode' => PlaylistDisplayMode::Slide,
            'direction' => PlaylistDirection::Left,
            'transition_duration_ms' => 500,
            'enabled' => true,
        ]);
    }

    #[Test]
    public function deleting_a_playlist_item_closes_the_edit_modal(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();
        $item = PlaylistItem::factory()->for($playlist)->create();

        $this->actingAs($user);

        Livewire::test(PlaylistItemsRelationManager::class, [
            'ownerRecord' => $playlist,
            'pageClass' => EditPlaylist::class,
        ])
            ->callTableAction(['edit', 'delete'], $item)
            ->assertSet('mountedActions', [])
            ->assertDispatched('refresh-playlist-counters');

        $this->assertDatabaseMissing('playlist_items', [
            'id' => $item->id,
        ]);
    }

    #[Test]
    public function playlist_content_counter_updates_when_an_item_is_added(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->create();
        $content = Content::factory()->create(['name' => 'Météo']);

        $this->actingAs($user);

        $page = Livewire::test(EditPlaylist::class, ['record' => $playlist->getRouteKey()]);

        $this->assertSame(0, $this->playlistContentCount($page->html()));

        Livewire::test(PlaylistItemsRelationManager::class, [
            'ownerRecord' => $playlist,
            'pageClass' => EditPlaylist::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'content_id' => $content->id,
                'order' => 1,
                'duration_seconds' => 10,
                'display_mode' => PlaylistDisplayMode::Static,
                'enabled' => true,
            ])
            ->assertDispatched('refresh-playlist-counters');

        $page->dispatch('refresh-playlist-counters');

        $this->assertSame(1, $this->playlistContentCount($page->html()));
    }

    private function playlistContentCount(string $html): int
    {
        $this->assertMatchesRegularExpression(
            '/Contenus de la playlist[\s\S]{0,800}fi-badge-label">\s*(\d+)\s*</',
            $html,
        );

        preg_match('/Contenus de la playlist[\s\S]{0,800}fi-badge-label">\s*(\d+)\s*</', $html, $matches);

        return (int) $matches[1];
    }
}
