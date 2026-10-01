<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayPlaylist;
use App\Models\Playlist;
use App\Support\ContentType;
use App\Support\Preview\PanelPreview;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_one_playlist_assigned_to_one_display_with_only_available_modules(): void
    {
        $this->seed(DemoSeeder::class);

        $playlist = Playlist::query()->sole();
        $this->assertSame(1, Display::query()->count());
        $this->assertSame($playlist->id, DisplayPlaylist::query()->sole()->playlist_id);
        $this->assertSame(Content::query()->count(), $playlist->items()->count());
        $this->assertGreaterThan(15, $playlist->items()->count());
        $this->assertSame(
            [],
            Content::query()->whereIn('content_type', ContentType::awaitingExternalData())->pluck('name')->all(),
        );

        foreach (Content::query()->get() as $content) {
            $this->assertTrue($content->enabled, $content->name);
            $this->assertNotEmpty(app(PanelPreview::class)->renderContent($content)->litPixels(), $content->name);
        }
    }

    #[Test]
    public function running_it_again_replaces_the_demo_and_keeps_other_contents(): void
    {
        $mine = Content::factory()->create(['name' => 'Mon contenu']);

        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(1, Playlist::query()->count());
        $this->assertSame(1, DisplayPlaylist::query()->count());
        $this->assertSame(1, Display::query()->count());
        $this->assertSame(Playlist::query()->sole()->items()->count() + 1, Content::query()->count());
        $this->assertModelExists($mine);
    }
}
