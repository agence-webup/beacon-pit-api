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
    public function display_send_starts_a_stream_for_a_clock_but_not_for_static_text(): void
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

        $this->assertSame(0, DisplayStream::query()->count());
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
