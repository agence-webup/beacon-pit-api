<?php

namespace Tests\Feature;

use App\Models\Display;
use App\Models\DisplayPlaylist;
use App\Models\Playlist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayPlaylistTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function display_playlists_table_is_created_by_migration(): void
    {
        $this->assertTrue(Schema::hasTable('display_playlists'));
    }

    #[Test]
    public function display_has_many_display_playlists(): void
    {
        $display = Display::factory()->create();
        DisplayPlaylist::factory()->count(2)->for($display)->create();

        $this->assertCount(2, $display->fresh()->displayPlaylists);
    }

    #[Test]
    public function playlist_has_many_display_playlists(): void
    {
        $playlist = Playlist::factory()->create();
        DisplayPlaylist::factory()->count(2)->for($playlist)->create();

        $this->assertCount(2, $playlist->fresh()->displayPlaylists);
    }

    #[Test]
    public function assignment_defaults_priority_and_enabled(): void
    {
        $assignment = DisplayPlaylist::factory()->create([
            'starts_at' => null,
            'ends_at' => null,
        ]);

        $this->assertSame(0, $assignment->priority);
        $this->assertTrue($assignment->enabled);
        $this->assertNull($assignment->ends_at);
    }

    #[Test]
    public function deleting_display_cascades_to_assignments(): void
    {
        $display = Display::factory()->create();
        $assignment = DisplayPlaylist::factory()->for($display)->create();

        $display->delete();

        $this->assertDatabaseMissing('display_playlists', ['id' => $assignment->id]);
    }

    #[Test]
    public function deleting_playlist_cascades_to_assignments(): void
    {
        $playlist = Playlist::factory()->create();
        $assignment = DisplayPlaylist::factory()->for($playlist)->create();

        $playlist->delete();

        $this->assertDatabaseMissing('display_playlists', ['id' => $assignment->id]);
    }

    #[Test]
    public function every_user_can_update_the_assignments_of_any_display_via_policy(): void
    {
        $creator = User::factory()->create();
        $other = User::factory()->create();
        $display = Display::factory()->for($creator)->create();
        $assignment = DisplayPlaylist::factory()->for($display)->create();

        $this->assertTrue($other->can('update', $assignment));
        $this->assertTrue($creator->can('update', $assignment));
    }
}
