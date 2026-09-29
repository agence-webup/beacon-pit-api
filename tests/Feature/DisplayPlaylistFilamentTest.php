<?php

namespace Tests\Feature;

use App\Filament\Resources\Displays\Pages\EditDisplay;
use App\Filament\Resources\Displays\RelationManagers\DisplayPlaylistsRelationManager;
use App\Filament\Resources\Playlists\Pages\EditPlaylist;
use App\Filament\Resources\Playlists\RelationManagers\DisplaysRelationManager;
use App\Models\Display;
use App\Models\Playlist;
use App\Models\User;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayPlaylistFilamentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function user_can_assign_playlist_to_display_from_display_page(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();
        $playlist = Playlist::factory()->create(['name' => 'Rotation']);

        $this->actingAs($user);

        Livewire::test(DisplayPlaylistsRelationManager::class, [
            'ownerRecord' => $display,
            'pageClass' => EditDisplay::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'playlist_id' => $playlist->id,
                'priority' => 10,
                'enabled' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('display_playlists', [
            'display_id' => $display->id,
            'playlist_id' => $playlist->id,
            'priority' => 10,
            'enabled' => 1,
        ]);
    }

    #[Test]
    public function user_can_assign_display_to_playlist_from_playlist_page(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();
        $playlist = Playlist::factory()->create();

        $this->actingAs($user);

        Livewire::test(DisplaysRelationManager::class, [
            'ownerRecord' => $playlist,
            'pageClass' => EditPlaylist::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'display_id' => $display->id,
                'priority' => 5,
                'enabled' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('display_playlists', [
            'display_id' => $display->id,
            'playlist_id' => $playlist->id,
            'priority' => 5,
        ]);
    }
}
