<?php

namespace Tests\Feature;

use App\Models\AuthorizedSender;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayStream;
use App\Models\PixelArt;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\Definitions\PixelArtModuleDefinition;
use App\Support\Preview\PanelPreview;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PixelArtTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $sender = AuthorizedSender::factory()->allowing([SenderAbility::PixelArt])->create();
        $this->token = $sender->generateToken();
    }

    /**
     * @return array{drawing: list<array<string, int>>}
     */
    private function payload(int $r = 0, int $g = 150, int $b = 255): array
    {
        return ['drawing' => [
            ['x' => 7, 'y' => 6, 'r' => $r, 'g' => $g, 'b' => $b],
            ['x' => 58, 'y' => 10, 'r' => $r, 'g' => $g, 'b' => $b],
        ]];
    }

    private function pixelArtContent(): Content
    {
        $content = Content::factory()->create(['enabled' => true]);

        return app(ContentModuleSync::class)->sync($content, 'pixel-art', []);
    }

    #[Test]
    public function the_website_payload_is_stored(): void
    {
        $this->withToken($this->token)->postJson('/api/pixel-art', $this->payload())
            ->assertCreated()
            ->assertJsonPath('pixels', 2);

        $this->assertSame(
            [[7, 6, '#0096FF'], [58, 10, '#0096FF']],
            PixelArt::latest()->pixels,
        );
    }

    #[Test]
    public function a_cell_sent_twice_keeps_its_last_color(): void
    {
        $this->withToken($this->token)->postJson('/api/pixel-art', ['drawing' => [
            ['x' => 1, 'y' => 1, 'r' => 255, 'g' => 0, 'b' => 0],
            ['x' => 1, 'y' => 1, 'r' => 0, 'g' => 255, 'b' => 0],
        ]])->assertCreated();

        $this->assertSame([[1, 1, '#00FF00']], PixelArt::latest()->pixels);
    }

    #[Test]
    public function the_endpoint_needs_the_token(): void
    {
        $this->postJson('/api/pixel-art', $this->payload())->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/pixel-art', $this->payload())->assertUnauthorized();
        $this->withToken('')->postJson('/api/pixel-art', $this->payload())->assertUnauthorized();

        $this->assertSame(0, PixelArt::query()->count());
    }

    #[Test]
    public function invalid_drawings_are_refused(): void
    {
        foreach ([
            ['drawing' => [['x' => 64, 'y' => 0, 'r' => 0, 'g' => 0, 'b' => 0]]],
            ['drawing' => [['x' => 0, 'y' => 32, 'r' => 0, 'g' => 0, 'b' => 0]]],
            ['drawing' => [['x' => 0, 'y' => 0, 'r' => 256, 'g' => 0, 'b' => 0]]],
            ['drawing' => [['x' => 0, 'y' => 0, 'r' => 0, 'g' => 0]]],
            ['drawing' => 'nope'],
            [],
            ['drawing' => null],
        ] as $body) {
            $this->withToken($this->token)->postJson('/api/pixel-art', $body)->assertUnprocessable();
        }

        $this->assertSame(0, PixelArt::query()->count());
    }

    #[Test]
    public function an_empty_drawing_clears_the_panel_content(): void
    {
        $this->withToken($this->token)->postJson('/api/pixel-art', ['drawing' => []])->assertCreated();

        $this->assertSame([], app(PanelPreview::class)->renderContent($this->pixelArtContent())->litPixels());
    }

    #[Test]
    public function the_pixel_art_module_renders_the_latest_drawing(): void
    {
        $content = $this->pixelArtContent();

        $this->assertSame([], app(PanelPreview::class)->renderContent($content)->litPixels());

        $this->withToken($this->token)->postJson('/api/pixel-art', $this->payload())->assertCreated();
        $this->withToken($this->token)->postJson('/api/pixel-art', $this->payload(255, 0, 0))->assertCreated();

        $this->assertSame(
            [[7, 6, '#FF0000'], [58, 10, '#FF0000']],
            app(PanelPreview::class)->renderContent($content)->litPixels(),
        );
    }

    #[Test]
    public function a_new_drawing_refreshes_only_the_displays_showing_pixel_art(): void
    {
        $pixelArt = $this->pixelArtContent();
        $other = Content::factory()->create(['enabled' => true]);
        $showing = Display::factory()->create();
        $elsewhere = Display::factory()->create();

        foreach ([[$showing, $pixelArt], [$elsewhere, $other]] as [$display, $content]) {
            DisplayStream::query()->create([
                'display_id' => $display->id,
                'content_id' => $content->id,
                'needs_refresh' => false,
            ]);
        }

        $this->withToken($this->token)->postJson('/api/pixel-art', $this->payload())->assertCreated();

        $this->assertTrue(DisplayStream::query()->where('display_id', $showing->id)->first()->needs_refresh);
        $this->assertFalse(DisplayStream::query()->where('display_id', $elsewhere->id)->first()->needs_refresh);
    }

    #[Test]
    public function the_website_payload_is_flagged_as_coming_from_the_website(): void
    {
        $this->withToken($this->token)->postJson('/api/pixel-art', $this->payload())->assertCreated();

        $pixelArt = PixelArt::latest();

        $this->assertSame(PixelArt::SourceWebsite, $pixelArt->source);
        $this->assertNull($pixelArt->user_id);
    }

    #[Test]
    public function a_drawing_made_in_the_admin_never_counts_as_the_latest_received(): void
    {
        $fromWebsite = PixelArt::factory()->create();
        PixelArt::factory()->drawnInAdmin()->create();

        $this->assertTrue(PixelArt::latest()->is($fromWebsite));
    }

    #[Test]
    public function the_pixel_art_module_renders_a_chosen_admin_drawing(): void
    {
        PixelArt::factory()->create(['pixels' => [[0, 0, '#FFFFFF']]]);
        $drawing = PixelArt::factory()->drawnInAdmin()->create(['pixels' => [[3, 4, '#123456']]]);

        $content = Content::factory()->create(['enabled' => true]);
        $content = app(ContentModuleSync::class)->sync($content, 'pixel-art', ['source' => (string) $drawing->id]);

        $this->assertSame([[3, 4, '#123456']], app(PanelPreview::class)->renderContent($content)->litPixels());
    }

    #[Test]
    public function a_module_pointing_at_a_deleted_drawing_stays_blank(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin()->create();
        $content = Content::factory()->create(['enabled' => true]);
        $content = app(ContentModuleSync::class)->sync($content, 'pixel-art', ['source' => (string) $drawing->id]);

        $drawing->delete();

        $this->assertSame([], app(PanelPreview::class)->renderContent($content->fresh())->litPixels());
    }

    #[Test]
    public function only_the_latest_or_an_admin_drawing_can_be_picked_by_the_module(): void
    {
        $website = PixelArt::factory()->create();
        $admin = PixelArt::factory()->drawnInAdmin()->create();
        $rules = (new PixelArtModuleDefinition)->parameterValidationRules();

        foreach (['latest', (string) $admin->id] as $accepted) {
            $this->assertTrue(Validator::make(['source' => $accepted], $rules)->passes(), "[$accepted] should be accepted");
        }

        foreach ([(string) $website->id, '999999', 'nope'] as $refused) {
            $this->assertTrue(Validator::make(['source' => $refused], $rules)->fails(), "[$refused] should be refused");
        }
    }

    #[Test]
    public function saving_an_admin_drawing_refreshes_only_the_displays_showing_it(): void
    {
        $drawing = PixelArt::factory()->drawnInAdmin()->create();
        $showingDrawing = $this->streamShowing(app(ContentModuleSync::class)->sync(
            Content::factory()->create(['enabled' => true]),
            'pixel-art',
            ['source' => (string) $drawing->id],
        ));
        $showingLatest = $this->streamShowing($this->pixelArtContent());

        DisplayStream::query()->update(['needs_refresh' => false]);

        $drawing->update(['pixels' => [[1, 1, '#ABCDEF']]]);

        $this->assertTrue($showingDrawing->fresh()->needs_refresh);
        $this->assertFalse($showingLatest->fresh()->needs_refresh);
    }

    #[Test]
    public function a_new_admin_drawing_does_not_refresh_the_displays_showing_the_latest(): void
    {
        $showingLatest = $this->streamShowing($this->pixelArtContent());
        $showingLatest->update(['needs_refresh' => false]);

        PixelArt::factory()->drawnInAdmin()->create();

        $this->assertFalse($showingLatest->fresh()->needs_refresh);
    }

    private function streamShowing(Content $content): DisplayStream
    {
        return DisplayStream::query()->create([
            'display_id' => Display::factory()->create()->id,
            'content_id' => $content->id,
            'needs_refresh' => false,
        ]);
    }

    #[Test]
    public function cells_are_normalized_before_being_stored(): void
    {
        $cells = PixelArt::normalizeCells([
            [2, 1, '#aabbcc'],
            [2, 1, '#112233'],
            [64, 0, '#FFFFFF'],
            [0, 32, '#FFFFFF'],
            [0, 0, 'red'],
            [0, 0],
            'nope',
            [0, 0, '#000000'],
        ]);

        $this->assertSame([[0, 0, '#000000'], [2, 1, '#112233']], $cells);
    }
}
