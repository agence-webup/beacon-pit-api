<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Support\ContentType;
use App\Support\Display\DisplayPayload;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendDisplayContentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_command_queues_the_welcome_text_as_one_display_frame(): void
    {
        $display = Display::factory()->create([
            'identifier' => 'panel-64x32',
            'width' => 64,
            'height' => 32,
            'enabled' => true,
        ]);
        $content = $this->welcomeContent();

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'BIENVENUE A TROYES',
        ])
            ->expectsOutputToContain('Queued frame')
            ->expectsOutputToContain('accueil')
            ->expectsOutputToContain('no token')
            ->assertSuccessful();

        $frame = DisplayFrame::query()->sole();
        $pixels = app(PanelPreview::class)->renderContent($content->fresh())->litPixels();

        $this->assertSame($display->id, $frame->display_id);
        $this->assertSame(DisplayFrame::Pending, $frame->status);
        $this->assertSame($frame->frame_id, $frame->payload['id']);
        $this->assertSame('display', $frame->payload['type']);
        $this->assertSame(1, $frame->payload['protocol_version']);
        $this->assertIsInt($frame->payload['protocol_version']);
        $this->assertSame('DISPLAY', $frame->payload['mode']);
        $this->assertSame(DisplayPayload::InfiniteDuration, $frame->payload['duration']);
        $this->assertIsInt($frame->payload['duration']);
        $this->assertSame(64, $frame->payload['width']);
        $this->assertSame(32, $frame->payload['height']);
        $this->assertSame($pixels, $frame->payload['pixels']);
        $this->assertNotEmpty($pixels);
        $this->assertIsInt($frame->payload['pixels'][0][0]);
        $this->assertIsInt($frame->payload['pixels'][0][1]);
        $this->assertArrayNotHasKey('duration_seconds', $frame->payload);
        $this->assertArrayNotHasKey('display_mode', $frame->payload);
        $this->assertEqualsCanonicalizing(
            ['type', 'protocol_version', 'id', 'mode', 'duration', 'name', 'transition', 'width', 'height', 'pixels'],
            array_keys($frame->payload),
        );
        $this->assertSame($content->name, $frame->payload['name']);
    }

    #[Test]
    public function the_command_finds_the_welcome_content_by_its_seeder_name_and_duration(): void
    {
        Display::factory()->create([
            'identifier' => 'panel-64x32',
            'enabled' => true,
        ]);
        $this->welcomeContent();

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'Texte d’accueil',
            '--duration' => 10,
        ])->assertSuccessful();

        $this->assertSame(10, DisplayFrame::query()->sole()->payload['duration']);
    }

    #[Test]
    public function the_command_finds_a_content_by_id_and_marks_an_alert(): void
    {
        $display = Display::factory()->create([
            'identifier' => 'panel-64x32',
            'enabled' => true,
        ]);
        $content = Content::factory()->create([
            'name' => 'Alerte fermeture',
            'content_type' => ContentType::Alert,
            'enabled' => true,
        ]);
        app(ContentModuleSync::class)->sync($content, 'alert', [
            'message' => 'FERMETURE',
        ]);

        $this->artisan('display:send', [
            'identifier' => $display->identifier,
            'content' => (string) $content->id,
            '--duration' => 8,
        ])->assertSuccessful();

        $this->assertSame('ALERT', DisplayFrame::query()->sole()->payload['mode']);
    }

    #[Test]
    public function the_command_refuses_an_unknown_display_a_disabled_content_and_a_bad_duration(): void
    {
        $display = Display::factory()->create([
            'identifier' => 'panel-64x32',
            'enabled' => true,
        ]);
        $content = $this->welcomeContent();

        $this->artisan('display:send', [
            'identifier' => 'missing-panel',
            'content' => 'BIENVENUE A TROYES',
        ])->assertFailed();

        $content->update(['enabled' => false]);

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'BIENVENUE A TROYES',
        ])->assertFailed();

        $content->update(['enabled' => true]);
        $display->update(['enabled' => false]);

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'BIENVENUE A TROYES',
        ])->assertFailed();

        $display->update(['enabled' => true]);

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'BIENVENUE A TROYES',
            '--duration' => 0,
        ])->assertFailed();

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'absent',
        ])->assertFailed();

        $this->assertSame(0, DisplayFrame::query()->count());
    }

    #[Test]
    public function the_command_refuses_an_ambiguous_message(): void
    {
        Display::factory()->create([
            'identifier' => 'panel-64x32',
            'enabled' => true,
        ]);
        $this->welcomeContent();
        $second = Content::factory()->create([
            'name' => 'Autre texte',
            'enabled' => true,
        ]);
        app(ContentModuleSync::class)->sync($second, 'text', [
            'message' => 'BIENVENUE A TROYES',
        ]);

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'BIENVENUE A TROYES',
        ])->assertFailed();

        $this->assertSame(0, DisplayFrame::query()->count());
    }

    private function welcomeContent(): Content
    {
        $content = Content::factory()->create([
            'name' => 'Texte d’accueil',
            'content_type' => ContentType::Drawing,
            'enabled' => true,
        ]);

        return app(ContentModuleSync::class)->sync($content, 'text', [
            'message' => 'BIENVENUE A TROYES',
            'layout' => 'center',
        ]);
    }
}
