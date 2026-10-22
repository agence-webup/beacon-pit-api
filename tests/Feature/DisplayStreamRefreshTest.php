<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Support\ContentType;
use App\Support\Display\DisplayStreamRefresher;
use App\Support\Display\DisplayWebSocketServer;
use App\Support\Display\WebSocketConnection;
use App\Support\Display\WebSocketFrame;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\PanelPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayStreamRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Paris']);
    }

    #[Test]
    public function successive_clock_renders_can_show_different_times(): void
    {
        $content = $this->clockContent();

        $first = app(PanelPreview::class)->renderContent(
            $content,
            Carbon::parse('2026-09-29 14:30:01', 'Europe/Paris'),
        );
        $second = app(PanelPreview::class)->renderContent(
            $content,
            Carbon::parse('2026-09-29 14:30:02', 'Europe/Paris'),
        );

        $this->assertNotSame($first->litPixels(), $second->litPixels());
    }

    #[Test]
    public function display_send_records_the_wanted_state_for_a_clock_and_for_static_text(): void
    {
        Display::factory()->create(['identifier' => 'panel-64x32', 'enabled' => true]);
        $clock = $this->clockContent();
        $welcome = Content::factory()->create(['name' => 'Texte', 'enabled' => true]);
        app(ContentModuleSync::class)->sync($welcome, 'text', ['message' => 'BIENVENUE']);

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => (string) $clock->id,
            '--duration' => 12,
        ])->assertSuccessful();

        $stream = DisplayStream::query()->sole();
        $this->assertSame($clock->id, $stream->content_id);
        $this->assertSame(12, $stream->duration_seconds);
        $this->assertSame(1, $stream->refresh_interval_seconds);
        $this->assertNull($stream->last_refreshed_at);

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => (string) $welcome->id,
        ])->assertSuccessful();

        $stream = DisplayStream::query()->sole();
        $this->assertSame($welcome->id, $stream->content_id);
        $this->assertNull($stream->duration_seconds);
        $this->assertNull($stream->expires_at);
        $this->assertNull($stream->refresh_interval_seconds);
        $this->assertSame(2, DisplayFrame::query()->count());
    }

    #[Test]
    public function refresher_queues_a_new_frame_after_the_interval_using_the_display_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));
        $display = Display::factory()->create();
        $content = $this->clockContent();
        $stream = DisplayStream::query()->create([
            'display_id' => $display->id,
            'content_id' => $content->id,
            'duration_seconds' => 12,
            'refresh_interval_seconds' => 1,
            'expires_at' => now()->addSeconds(12),
            'last_refreshed_at' => now(),
        ]);

        $this->travel(1)->seconds();

        $queued = app(DisplayStreamRefresher::class)->refreshDue();

        $this->assertSame(1, $queued);
        $frame = DisplayFrame::query()->sole();
        $this->assertSame(DisplayFrame::Pending, $frame->status);
        $this->assertSame(12, $frame->payload['duration']);
        $this->assertModelExists($stream);
    }

    #[Test]
    public function a_refresh_that_renders_the_same_picture_queues_nothing_and_restarts_the_interval(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));
        $display = Display::factory()->create();
        $content = Content::factory()->create(['name' => 'Horloge', 'content_type' => ContentType::Datetime, 'enabled' => true]);
        app(ContentModuleSync::class)->sync($content, ContentType::Datetime, ['display' => 'time', 'time_format' => 'H:i']);
        $stream = DisplayStream::query()->create([
            'display_id' => $display->id,
            'content_id' => $content->id,
            'duration_seconds' => 120,
            'refresh_interval_seconds' => 1,
            'expires_at' => now()->addSeconds(120),
            'last_refreshed_at' => now(),
        ]);
        $refresher = app(DisplayStreamRefresher::class);

        $this->travel(1)->seconds();
        $this->assertSame(1, $refresher->refreshDue());

        // The panel dealt with the frame; the same minute on a clock without seconds brings nothing new to show.
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);
        $this->travel(1)->seconds();
        $this->assertSame(0, $refresher->refreshDue());
        $this->assertSame(1, DisplayFrame::query()->count());
        $this->assertTrue($stream->fresh()->last_refreshed_at->equalTo(now()));
    }

    #[Test]
    public function frames_are_pruned_once_dealt_with_or_obsolete(): void
    {
        $display = Display::factory()->create();
        $make = fn (string $status, Carbon $at) => DisplayFrame::query()->forceCreate([
            'display_id' => $display->id,
            'frame_id' => (string) Str::uuid(),
            'payload' => ['type' => 'display'],
            'status' => $status,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        $make(DisplayFrame::Acknowledged, now()->subHours(2));
        $make(DisplayFrame::Pending, now()->subHours(2));
        $make(DisplayFrame::Pending, now()->subDays(2));
        $recent = $make(DisplayFrame::Acknowledged, now()->subMinutes(5));

        $this->artisan('model:prune', ['--model' => [DisplayFrame::class]])->assertSuccessful();

        $this->assertSame(2, DisplayFrame::query()->count());
        $this->assertModelExists($recent);
    }

    #[Test]
    public function websocket_loop_sends_a_refreshed_clock_frame_with_a_new_id_and_duration(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $content = $this->clockContent();

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => (string) $content->id,
            '--duration' => 12,
        ])->assertSuccessful();

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);
        $first = $this->readTextMessages($client)[0];

        $this->travel(1)->seconds();
        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);
        $second = $this->readTextMessages($client)[0];

        $this->assertSame('display', $first['type']);
        $this->assertSame('display', $second['type']);
        $this->assertSame(12, $first['duration']);
        $this->assertSame(12, $second['duration']);
        $this->assertNotSame($first['id'], $second['id']);
        $this->assertNotSame($first['pixels'], $second['pixels']);
        $this->assertSame(2, DisplayFrame::query()->where('status', DisplayFrame::Sent)->count());
    }

    #[Test]
    public function a_content_without_duration_stays_on_the_display_and_is_never_expired(): void
    {
        $display = Display::factory()->create(['identifier' => 'panel-64x32']);
        $content = $this->textContent('BONJOUR');

        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $content->id])
            ->assertSuccessful();

        $this->travel(7)->days();

        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame($content->id, DisplayStream::query()->where('display_id', $display->id)->sole()->content_id);
    }

    #[Test]
    public function editing_the_displayed_content_replaces_the_waiting_frame_with_a_fresh_one(): void
    {
        Display::factory()->create(['identifier' => 'panel-64x32']);
        $content = $this->textContent('BONJOUR');
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $content->id])
            ->assertSuccessful();
        $first = DisplayFrame::query()->sole();

        app(ContentModuleSync::class)->sync($content->fresh(), 'text', ['message' => 'AU REVOIR']);

        $this->assertTrue(DisplayStream::query()->sole()->needs_refresh);
        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());

        $frame = DisplayFrame::query()->sole();
        $this->assertNotSame($first->frame_id, $frame->frame_id);
        $this->assertNotSame($first->payload['pixels'], $frame->payload['pixels']);
        $this->assertFalse(DisplayStream::query()->sole()->needs_refresh);
        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());
    }

    #[Test]
    public function saving_a_content_without_visible_change_does_not_resend_the_frame(): void
    {
        $display = Display::factory()->create(['identifier' => 'panel-64x32']);
        $content = $this->textContent('BONJOUR');
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $content->id])
            ->assertSuccessful();
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $content->fresh()->update(['description' => 'Nouvelle description']);

        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame(1, DisplayFrame::query()->where('display_id', $display->id)->count());
        $this->assertFalse(DisplayStream::query()->sole()->needs_refresh);
    }

    #[Test]
    public function an_edit_shows_on_every_display_showing_the_content(): void
    {
        Display::factory()->create(['identifier' => 'panel-a']);
        Display::factory()->create(['identifier' => 'panel-b']);
        $content = $this->textContent('BONJOUR');

        foreach (['panel-a', 'panel-b'] as $identifier) {
            $this->artisan('display:send', ['identifier' => $identifier, 'content' => (string) $content->id])->assertSuccessful();
        }

        app(ContentModuleSync::class)->sync($content->fresh(), 'text', ['message' => 'AU REVOIR']);

        $this->assertSame(2, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame(2, DisplayFrame::query()->count());
    }

    #[Test]
    public function disabling_or_deleting_the_displayed_content_clears_the_panel(): void
    {
        $display = Display::factory()->create(['identifier' => 'panel-64x32']);
        $content = $this->textContent('BONJOUR');
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $content->id])
            ->assertSuccessful();

        $content->fresh()->update(['enabled' => false]);

        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame('clear', DisplayFrame::query()->sole()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());

        $other = $this->textContent('SALUT');
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $other->id])
            ->assertSuccessful();

        $other->delete();

        $clears = DisplayFrame::query()->where('display_id', $display->id)->where('status', DisplayFrame::Pending)->get();
        $this->assertSame('clear', $clears->last()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());
    }

    #[Test]
    public function a_temporary_content_gives_the_panel_back_to_the_previous_one(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));
        Display::factory()->create(['identifier' => 'panel-64x32']);
        $base = $this->textContent('BASE');
        $alert = $this->textContent('ALERTE');

        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $base->id])->assertSuccessful();
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $alert->id, '--duration' => 30])->assertSuccessful();

        $stream = DisplayStream::query()->sole();
        $this->assertSame($alert->id, $stream->content_id);
        $this->assertSame($base->id, $stream->previous_content_id);
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $this->travel(29)->seconds();
        $this->assertSame(0, app(DisplayStreamRefresher::class)->refreshDue());

        $this->travel(2)->seconds();
        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());

        $restored = DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole();
        $this->assertSame(
            app(PanelPreview::class)->renderContent($base->fresh())->litPixels(),
            $restored->payload['pixels'],
        );
        $stream = DisplayStream::query()->sole();
        $this->assertSame($base->id, $stream->content_id);
        $this->assertNull($stream->previous_content_id);
        $this->assertNull($stream->expires_at);
    }

    #[Test]
    public function a_temporary_content_with_nothing_underneath_clears_the_panel_when_it_ends(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));
        Display::factory()->create(['identifier' => 'panel-64x32']);
        $alert = $this->textContent('ALERTE');

        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $alert->id, '--duration' => 10])->assertSuccessful();
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        $this->travel(11)->seconds();

        $this->assertSame(1, app(DisplayStreamRefresher::class)->refreshDue());
        $this->assertSame('clear', DisplayFrame::query()->where('status', DisplayFrame::Pending)->sole()->payload['type']);
        $this->assertSame(0, DisplayStream::query()->count());
    }

    #[Test]
    public function a_second_temporary_content_still_returns_to_the_original_content(): void
    {
        Display::factory()->create(['identifier' => 'panel-64x32']);
        $base = $this->textContent('BASE');

        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $base->id])->assertSuccessful();
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $this->textContent('A')->id, '--duration' => 30])->assertSuccessful();
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $this->textContent('B')->id, '--duration' => 30])->assertSuccessful();

        $this->assertSame($base->id, DisplayStream::query()->sole()->previous_content_id);
    }

    #[Test]
    public function a_reconnecting_panel_gets_the_wanted_state_again(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $content = $this->textContent('BONJOUR');
        $this->artisan('display:send', ['identifier' => 'panel-64x32', 'content' => (string) $content->id])->assertSuccessful();
        DisplayFrame::query()->update(['status' => DisplayFrame::Acknowledged]);

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);
        $messages = $this->readTextMessages($client);

        $this->assertCount(1, $messages);
        $this->assertSame('display', $messages[0]['type']);
        $this->assertSame(
            app(PanelPreview::class)->renderContent($content->fresh())->litPixels(),
            $messages[0]['pixels'],
        );
        $this->assertSame($display->id, DisplayStream::query()->sole()->display_id);
    }

    private function textContent(string $message): Content
    {
        $content = Content::factory()->create(['name' => "Texte {$message}", 'enabled' => true]);

        return app(ContentModuleSync::class)->sync($content, 'text', ['message' => $message]);
    }

    private function clockContent(): Content
    {
        $content = Content::factory()->create([
            'name' => 'Horloge',
            'content_type' => ContentType::Datetime,
            'enabled' => true,
        ]);

        return app(ContentModuleSync::class)->sync($content, ContentType::Datetime, [
            'display' => 'time',
            'time_format' => 'H:i:s',
        ]);
    }

    private function displayWithToken(string $identifier, string $plainText): Display
    {
        $display = Display::factory()->create([
            'identifier' => $identifier,
            'enabled' => true,
            'last_seen_at' => null,
        ]);

        Str::createRandomStringsUsing(fn (): string => $plainText);

        try {
            $display->generateToken();
        } finally {
            Str::createRandomStringsNormally();
        }

        return $display->fresh();
    }

    /**
     * @return array{0: resource, 1: WebSocketConnection|null}
     */
    private function openSocket(): array
    {
        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($sockets);

        [$server, $client] = $sockets;
        stream_set_blocking($server, true);
        stream_set_blocking($client, true);

        fwrite($client, implode("\r\n", [
            'GET /ws HTTP/1.1',
            'Host: localhost',
            'Upgrade: websocket',
            'Connection: Upgrade',
            'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==',
            'Sec-WebSocket-Version: 13',
            '',
            '',
        ]));
        fflush($client);

        $connection = WebSocketConnection::accept($server, '/ws');

        return [$client, $connection];
    }

    /**
     * @param  resource  $client
     */
    private function authenticate($client, WebSocketConnection $connection, string $identifier, string $token): void
    {
        fwrite($client, WebSocketFrame::encode(
            WebSocketFrame::OpcodeText,
            (string) json_encode([
                'type' => 'hello',
                'protocol_version' => 1,
                'identifier' => $identifier,
                'token' => $token,
            ], JSON_THROW_ON_ERROR),
            masked: true,
            maskKey: 'mask',
        ));
        fflush($client);
        $connection->readIncoming();
        $this->readTextMessages($client);
    }

    /**
     * @param  resource  $client
     * @return list<array<string, mixed>>
     */
    private function readHttp($client): string
    {
        $data = '';
        stream_set_timeout($client, 2);

        while (! str_contains($data, "\r\n\r\n")) {
            $chunk = fread($client, 2048);

            if (! is_string($chunk) || $chunk === '') {
                break;
            }

            $data .= $chunk;
        }

        return $data;
    }

    /**
     * @param  resource  $client
     * @return list<array<string, mixed>>
     */
    private function readTextMessages($client): array
    {
        stream_set_blocking($client, true);
        stream_set_timeout($client, 2);
        $chunk = fread($client, 65536);

        return $this->textMessages(is_string($chunk) ? $chunk : '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function textMessages(string $buffer): array
    {
        $messages = [];

        while (($frame = WebSocketFrame::tryDecode($buffer)) !== null) {
            if ($frame['opcode'] !== WebSocketFrame::OpcodeText) {
                continue;
            }

            $decoded = json_decode($frame['payload'], true);

            if (is_array($decoded)) {
                $messages[] = $decoded;
            }
        }

        return $messages;
    }
}
