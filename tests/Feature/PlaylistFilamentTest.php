<?php

namespace Tests\Feature;

use App\Filament\Resources\Playlists\Pages\CreatePlaylist;
use App\Filament\Resources\Playlists\Pages\EditPlaylist;
use App\Filament\Resources\Playlists\Pages\ListPlaylists;
use App\Filament\Resources\Playlists\Pages\ViewPlaylist;
use App\Filament\Resources\Playlists\RelationManagers\PlaylistItemsRelationManager;
use App\Models\Content;
use App\Models\Playlist;
use App\Models\User;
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

        Livewire::test(CreatePlaylist::class)
            ->fillForm([
                'name' => 'Rotation principale',
                'description' => 'Séquence du hall',
                'enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('playlists', [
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
                'display_mode' => PlaylistDisplayMode::Scroll,
                'direction' => null,
                'speed' => null,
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
}
