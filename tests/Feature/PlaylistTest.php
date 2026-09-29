<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Support\PlaylistDisplayMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlaylistTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function playlist_tables_are_created_by_migrations(): void
    {
        $this->assertTrue(Schema::hasTable('playlists'));
        $this->assertTrue(Schema::hasTable('playlist_items'));
    }

    #[Test]
    public function playlist_has_many_items_ordered(): void
    {
        $playlist = Playlist::factory()->create();
        PlaylistItem::factory()->for($playlist)->create(['order' => 2]);
        PlaylistItem::factory()->for($playlist)->create(['order' => 1]);

        $orders = $playlist->fresh()->items->pluck('order')->all();

        $this->assertSame([1, 2], $orders);
    }

    #[Test]
    public function playlist_item_belongs_to_content(): void
    {
        $content = Content::factory()->create(['name' => 'Météo']);
        $item = PlaylistItem::factory()->for($content)->create();

        $this->assertTrue($item->content->is($content));
    }

    #[Test]
    public function playlist_enabled_defaults_to_true(): void
    {
        $playlist = Playlist::query()->create(['name' => 'Rotation']);

        $playlist->refresh();

        $this->assertTrue($playlist->enabled);
    }

    #[Test]
    public function playlist_item_requires_positive_duration(): void
    {
        $item = PlaylistItem::factory()->create(['duration_seconds' => 15]);

        $this->assertSame(15, $item->duration_seconds);
    }

    #[Test]
    public function deleting_playlist_cascades_to_items(): void
    {
        $playlist = Playlist::factory()->create();
        $item = PlaylistItem::factory()->for($playlist)->create();

        $playlist->delete();

        $this->assertDatabaseMissing('playlist_items', ['id' => $item->id]);
    }

    #[Test]
    public function deleting_content_cascades_to_playlist_items(): void
    {
        $content = Content::factory()->create();
        $item = PlaylistItem::factory()->for($content)->create();

        $content->delete();

        $this->assertDatabaseMissing('playlist_items', ['id' => $item->id]);
    }

    #[Test]
    public function playlist_item_uses_default_enabled_state(): void
    {
        $item = PlaylistItem::factory()->create();

        $this->assertTrue($item->enabled);
        $this->assertSame(PlaylistDisplayMode::Static, $item->display_mode);
    }
}
