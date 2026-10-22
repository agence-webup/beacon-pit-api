<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Support\ContentType;
use App\Support\Display\DisplayConnectionRegistry;
use App\Support\Display\DisplayWebSocketServer;
use App\Support\Display\WebSocketConnection;
use App\Support\Display\WebSocketFrame;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayWebSocketTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $loggedLines = [];

    #[Test]
    public function hello_returns_ack_and_marks_only_that_display_seen(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        $other = $this->displayWithToken('display-02', 'token-display-02-0123456789abcdef');
        $this->captureLogs();
        [$client, $connection] = $this->openSocket();

        $this->assertStringContainsString('HTTP/1.1 101 Switching Protocols', $this->readHttp($client));
        $this->assertStringContainsString('Sec-WebSocket-Accept: s3pPLMBiTxaQ9kYGzzhZRbK+xOo=', $this->readStoredHttp());

        $this->sendJson($client, $this->hello('display-01', 'token-display-01-0123456789abcdef', [
            'enabled' => false,
            'name' => 'piraté',
            'token_hash' => 'stolen',
        ]));
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'hello.ack',
                'protocol_version' => 1,
                'display_id' => $display->id,
            ],
        ], $this->readTextMessages($client));
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertNull($other->fresh()->last_seen_at);
        $this->assertTrue($display->fresh()->enabled);
        $this->assertSame('Panneau', $display->fresh()->name);
        $this->assertNotSame('stolen', $display->fresh()->token_hash);
        $this->assertStringNotContainsString('token-display-01-0123456789abcdef', implode("\n", $this->loggedLines));
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function fragmented_hello_authenticates_the_display(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $payload = (string) json_encode($this->hello('display-01', 'token-display-01-0123456789abcdef'), JSON_THROW_ON_ERROR);
        $split = intdiv(strlen($payload), 2);
        fwrite($client, WebSocketFrame::encode(WebSocketFrame::OpcodeText, substr($payload, 0, $split), masked: true, fin: false, maskKey: 'mask'));
        fwrite($client, WebSocketFrame::encode(WebSocketFrame::OpcodeContinuation, substr($payload, $split), masked: true, fin: true, maskKey: 'mask'));
        fflush($client);
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'hello.ack',
                'protocol_version' => 1,
                'display_id' => $display->id,
            ],
        ], $this->readTextMessages($client));
    }

    #[Test]
    public function wrong_token_closes_the_socket_without_touching_last_seen(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        $this->captureLogs();
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $this->sendJson($client, $this->hello('display-01', 'wrong-token-0123456789abcdefghij'));
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'error',
                'protocol_version' => 1,
                'message' => 'Unauthorized',
            ],
        ], $this->readTextMessages($client));
        $this->assertTrue($connection->isClosed());
        $this->assertNull($display->fresh()->last_seen_at);
        $this->assertStringNotContainsString('wrong-token-0123456789abcdefghij', implode("\n", $this->loggedLines));
    }

    #[Test]
    public function unknown_identifier_is_rejected_like_a_wrong_token(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $this->sendJson($client, $this->hello('missing-display', 'token-display-01-0123456789abcdef'));
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'error',
                'protocol_version' => 1,
                'message' => 'Unauthorized',
            ],
        ], $this->readTextMessages($client));
        $this->assertTrue($connection->isClosed());
        $this->assertNull($display->fresh()->last_seen_at);
    }

    #[Test]
    public function disabled_display_is_rejected(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef', enabled: false);
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $this->sendJson($client, $this->hello('display-01', 'token-display-01-0123456789abcdef'));
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'error',
                'protocol_version' => 1,
                'message' => 'Unauthorized',
            ],
        ], $this->readTextMessages($client));
        $this->assertNull($display->fresh()->last_seen_at);
        $this->assertTrue($connection->isClosed());
    }

    #[Test]
    public function hello_with_another_protocol_version_is_rejected(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $this->sendJson($client, [
            'type' => 'hello',
            'protocol_version' => 2,
            'identifier' => 'display-01',
            'token' => 'token-display-01-0123456789abcdef',
        ]);
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'error',
                'protocol_version' => 1,
                'message' => 'Unauthorized',
            ],
        ], $this->readTextMessages($client));
        $this->assertNull($display->fresh()->last_seen_at);
    }

    #[Test]
    public function message_before_hello_closes_the_socket(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $this->sendJson($client, [
            'type' => 'ping',
            'protocol_version' => 1,
        ]);
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'error',
                'protocol_version' => 1,
                'message' => 'Unauthorized',
            ],
        ], $this->readTextMessages($client));
        $this->assertTrue($connection->isClosed());
        $this->assertNull($display->fresh()->last_seen_at);
    }

    #[Test]
    public function invalid_json_before_hello_is_rejected(): void
    {
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        fwrite($client, WebSocketFrame::encode(WebSocketFrame::OpcodeText, '{', masked: true, maskKey: 'mask'));
        fflush($client);
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'error',
                'protocol_version' => 1,
                'message' => 'Unauthorized',
            ],
        ], $this->readTextMessages($client));
        $this->assertTrue($connection->isClosed());
    }

    #[Test]
    public function pong_updates_last_seen_at(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $connectedAt = $display->fresh()->last_seen_at?->getTimestamp();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'pong',
            'protocol_version' => 1,
        ]);
        $connection->readIncoming();

        $this->assertSame([], $this->readAvailableText($client));
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertNotSame($connectedAt, now()->getTimestamp());
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function pong_with_another_protocol_version_leaves_last_seen_unchanged(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $connectedAt = $display->fresh()->last_seen_at?->getTimestamp();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'pong',
            'protocol_version' => 2,
        ]);
        $connection->readIncoming();

        $this->assertSame($connectedAt, $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function display_ack_updates_last_seen_at(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'display.ack',
            'protocol_version' => 1,
            'id' => '8b0b0d2e-6c0a-4f0e-9b1a-6d5c2a9e3f10',
        ]);
        $connection->readIncoming();

        $this->assertSame([], $this->readAvailableText($client));
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function display_ack_without_an_id_leaves_last_seen_unchanged(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $connectedAt = $display->fresh()->last_seen_at?->getTimestamp();
        $this->captureLogs();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'display.ack',
            'protocol_version' => 1,
        ]);
        $connection->readIncoming();

        $this->assertSame($connectedAt, $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertFalse(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'Display frame acknowledged'),
        ));
    }

    #[Test]
    public function authenticated_ping_returns_pong_and_an_unknown_type_stays_connected(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $connectedAt = $display->fresh()->last_seen_at?->getTimestamp();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'future',
            'protocol_version' => 1,
        ]);
        fwrite($client, WebSocketFrame::encode(
            WebSocketFrame::OpcodeText,
            (string) json_encode(['type' => 'ping', 'protocol_version' => 1], JSON_THROW_ON_ERROR),
            masked: true,
            maskKey: 'mask',
        ));
        fflush($client);
        $connection->readIncoming();

        $this->assertSame([
            [
                'type' => 'pong',
                'protocol_version' => 1,
            ],
        ], $this->readTextMessages($client));
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertNotSame($connectedAt, now()->getTimestamp());
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function server_ping_is_sent_only_after_the_interval_on_an_authenticated_socket(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);

        $this->assertFalse($connection->applicationPingIsDue(30, microtime(true) + 30));

        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $this->assertFalse($connection->applicationPingIsDue(0, microtime(true) + 100));

        $connection->sendApplicationPingIfDue(30, microtime(true));
        $this->assertSame([], $this->readAvailableText($client));

        $connection->sendApplicationPingIfDue(30, microtime(true) + 30);

        $this->assertSame([
            [
                'type' => 'ping',
                'protocol_version' => 1,
            ],
        ], $this->readTextMessages($client));
        $this->assertFalse($connection->isClosed());
        $this->assertNotNull($display->fresh()->last_seen_at);
    }

    #[Test]
    public function an_unauthenticated_socket_cannot_send_and_is_not_indexed(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $registry = app(DisplayConnectionRegistry::class);

        $registry->sync($connection);

        $this->assertFalse($connection->sendMessage($this->sampleFrame('frame-too-soon')));
        $this->assertSame([], $this->readAvailableText($client));
        $this->assertNull($registry->get($display->id));
    }

    #[Test]
    public function registry_indexes_the_authenticated_display_and_drops_a_closed_socket(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $registry = app(DisplayConnectionRegistry::class);

        $registry->sync($connection);

        $this->assertSame($connection, $registry->get($display->id));

        $connection->close();

        $this->assertNull($registry->get($display->id));
    }

    #[Test]
    public function websocket_server_sends_one_welcome_frame_to_the_connected_display(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $other = $this->displayWithToken('display-02', 'token-display-02-0123456789abcdef');
        $content = Content::factory()->create([
            'name' => 'Texte d’accueil',
            'content_type' => ContentType::Drawing,
            'enabled' => true,
        ]);
        app(ContentModuleSync::class)->sync($content, 'text', [
            'message' => 'BIENVENUE A TROYES',
            'layout' => 'center',
        ]);

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        $this->artisan('display:send', [
            'identifier' => 'panel-64x32',
            'content' => 'BIENVENUE A TROYES',
            '--duration' => 10,
        ])->assertSuccessful();

        $waiting = DisplayFrame::query()->create([
            'display_id' => $other->id,
            'frame_id' => '11111111-1111-4111-8111-111111111111',
            'payload' => $this->sampleFrame('11111111-1111-4111-8111-111111111111'),
            'status' => DisplayFrame::Pending,
        ]);
        $frame = DisplayFrame::query()->where('display_id', $display->id)->sole();
        $this->captureLogs();

        $open = app(DisplayWebSocketServer::class)->refreshConnections([$connection]);
        $messages = $this->readTextMessages($client);

        $this->assertSame([$connection], $open);
        $this->assertCount(1, $messages);
        $this->assertSame('display', $messages[0]['type']);
        $this->assertSame(1, $messages[0]['protocol_version']);
        $this->assertIsInt($messages[0]['protocol_version']);
        $this->assertSame($frame->frame_id, $messages[0]['id']);
        $this->assertSame('DISPLAY', $messages[0]['mode']);
        $this->assertSame(10, $messages[0]['duration']);
        $this->assertIsInt($messages[0]['duration']);
        $this->assertSame(64, $messages[0]['width']);
        $this->assertSame(32, $messages[0]['height']);
        $this->assertSame($frame->payload['pixels'], $messages[0]['pixels']);
        $this->assertNotEmpty($messages[0]['pixels']);
        $this->assertIsInt($messages[0]['pixels'][0][0]);
        $this->assertIsInt($messages[0]['pixels'][0][1]);
        $this->assertSame('#FFFFFF', $messages[0]['pixels'][0][2]);
        $this->assertSame(DisplayFrame::Sent, $frame->fresh()->status);
        $this->assertSame(DisplayFrame::Pending, $waiting->fresh()->status);
        $this->assertTrue(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'Display frame sent') && str_contains($line, (string) $frame->frame_id),
        ));
        $this->assertStringNotContainsString('token-panel-64x32-0123456789abcdef', implode("\n", $this->loggedLines));

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);

        $this->assertSame([], $this->readAvailableText($client));
    }

    #[Test]
    public function a_dimmed_panel_receives_its_brightness_when_it_connects(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $display->update(['brightness' => 40]);

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);
        $messages = $this->readTextMessages($client);

        $this->assertCount(1, $messages);
        $this->assertSame('brightness', $messages[0]['type']);
        $this->assertSame(1, $messages[0]['protocol_version']);
        $this->assertSame(40, $messages[0]['brightness']);
        $this->assertNotEmpty($messages[0]['id']);
        $this->assertSame(DisplayFrame::Sent, DisplayFrame::query()->where('frame_id', $messages[0]['id'])->sole()->status);

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);

        $this->assertSame([], $this->readAvailableText($client));
    }

    #[Test]
    public function a_panel_at_full_brightness_is_not_sent_anything_when_it_connects(): void
    {
        $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);

        $this->assertSame([], $this->readAvailableText($client));
        $this->assertSame(0, DisplayFrame::query()->count());
    }

    #[Test]
    public function the_journal_notes_when_a_panel_connects_and_when_it_is_lost(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server = app(DisplayWebSocketServer::class);

        $server->refreshConnections([$connection]);
        $server->refreshConnections([$connection]);

        $this->assertSame([DisplayEvent::Connected], DisplayEvent::query()->where('display_id', $display->id)->pluck('type')->all());

        $connection->close();
        $server->refreshConnections([$connection]);
        $server->refreshConnections([$connection]);

        $this->assertSame(
            [DisplayEvent::Connected, DisplayEvent::Disconnected],
            DisplayEvent::query()->where('display_id', $display->id)->orderBy('id')->pluck('type')->all(),
        );
    }

    #[Test]
    public function a_replaced_old_socket_is_not_noted_as_a_lost_panel(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        [$first, $old] = $this->openSocket();
        $this->readHttp($first);
        $this->authenticate($first, $old, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server = app(DisplayWebSocketServer::class);
        $server->refreshConnections([$old]);

        [$second, $new] = $this->openSocket();
        $this->readHttp($second);
        $this->authenticate($second, $new, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server->refreshConnections([$old, $new]);
        $old->close();
        $server->refreshConnections([$old, $new]);

        $this->assertSame(0, DisplayEvent::query()->where('display_id', $display->id)->where('type', DisplayEvent::Disconnected)->count());
    }

    #[Test]
    public function a_panel_coming_back_closes_its_old_socket_and_is_noted_connected_once(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        [$first, $old] = $this->openSocket();
        $this->readHttp($first);
        $this->authenticate($first, $old, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server = app(DisplayWebSocketServer::class);
        $server->refreshConnections([$old]);

        [$second, $new] = $this->openSocket();
        $this->readHttp($second);
        $this->authenticate($second, $new, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server->refreshConnections([$old, $new]);
        $server->refreshConnections([$old, $new]);
        $server->refreshConnections([$old, $new]);

        $this->assertTrue($old->isClosed());
        $this->assertFalse($new->isClosed());
        $this->assertSame($new, app(DisplayConnectionRegistry::class)->get($display->id));
        $this->assertSame(2, DisplayEvent::query()->where('display_id', $display->id)->where('type', DisplayEvent::Connected)->count());
    }

    #[Test]
    public function an_authenticated_socket_is_silent_only_after_the_given_time_without_receiving(): void
    {
        $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        $this->assertFalse($connection->isSilentFor(90, microtime(true)));
        $this->assertTrue($connection->isSilentFor(90, microtime(true) + 91));
    }

    #[Test]
    public function a_connected_panel_that_is_disabled_deleted_expired_or_given_a_new_token_is_dropped_with_the_reason(): void
    {
        $scenarios = [
            'disabled' => fn (Display $display) => $display->update(['enabled' => false]),
            'deleted' => fn (Display $display) => $display->delete(),
            'token_expired' => fn (Display $display) => $display->update(['token_expires_at' => now()->subMinute()]),
            'token_replaced' => fn (Display $display) => $display->generateToken(),
        ];

        foreach ($scenarios as $reason => $change) {
            $display = $this->displayWithToken("panel-{$reason}", "token-{$reason}-0123456789abcdef");
            [$client, $connection] = $this->openSocket();
            $this->readHttp($client);
            $this->authenticate($client, $connection, "panel-{$reason}", "token-{$reason}-0123456789abcdef");

            $change($display);
            $connection->dropIfRevoked(5, microtime(true) + 6);

            $this->assertSame([
                [
                    'type' => 'error',
                    'protocol_version' => 1,
                    'message' => 'Unauthorized',
                    'reason' => $reason,
                ],
            ], $this->readTextMessages($client), $reason);
            $this->assertTrue($connection->isClosed(), $reason);
            $this->assertFalse($connection->takeAuthenticationFailure(), "{$reason} must not count towards a ban");
        }
    }

    #[Test]
    public function an_allowed_panel_stays_connected_and_the_check_waits_for_its_interval(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');

        $connection->dropIfRevoked(5, microtime(true) + 6);
        $this->assertFalse($connection->isClosed());

        // Disabled just now, but the last check is too recent to look again.
        $display->update(['enabled' => false]);
        $connection->dropIfRevoked(5, microtime(true) + 7);
        $this->assertFalse($connection->isClosed());

        $connection->dropIfRevoked(5, microtime(true) + 12);
        $this->assertTrue($connection->isClosed());
    }

    #[Test]
    public function the_panel_goes_dark_and_comes_back_with_the_night_window(): void
    {
        config(['app.display_timezone' => 'Europe/Paris']);
        $this->travelTo(Carbon::parse('2026-10-01 21:59:30', 'Europe/Paris'));
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $display->update([
            'brightness' => 90,
            'night_mode_enabled' => true,
            'night_starts_at' => '22:00',
            'night_ends_at' => '07:00',
            'night_brightness' => 0,
        ]);

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server = app(DisplayWebSocketServer::class);

        $server->refreshConnections([$connection]);
        $this->assertSame([90], array_column($this->readTextMessages($client), 'brightness'));

        $this->travel(1)->minute();
        $server->refreshConnections([$connection]);
        $this->assertSame([0], array_column($this->readTextMessages($client), 'brightness'));

        $server->refreshConnections([$connection]);
        $this->assertSame([], $this->readAvailableText($client));

        $this->travelTo(Carbon::parse('2026-10-02 07:00:05', 'Europe/Paris'));
        $server->refreshConnections([$connection]);
        $this->assertSame([90], array_column($this->readTextMessages($client), 'brightness'));
    }

    #[Test]
    public function editing_the_brightness_reaches_a_connected_panel(): void
    {
        $display = $this->displayWithToken('panel-64x32', 'token-panel-64x32-0123456789abcdef');

        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'panel-64x32', 'token-panel-64x32-0123456789abcdef');
        $server = app(DisplayWebSocketServer::class);
        $server->refreshConnections([$connection]);

        $display->update(['brightness' => 25]);
        $server->refreshConnections([$connection]);

        $this->assertSame([25], array_column($this->readTextMessages($client), 'brightness'));
    }

    #[Test]
    public function a_pending_frame_stays_queued_until_its_display_is_connected(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $frame = DisplayFrame::query()->create([
            'display_id' => $display->id,
            'frame_id' => '22222222-2222-4222-8222-222222222222',
            'payload' => $this->sampleFrame('22222222-2222-4222-8222-222222222222'),
            'status' => DisplayFrame::Pending,
        ]);
        $invalid = DisplayFrame::query()->create([
            'display_id' => $display->id,
            'frame_id' => '33333333-3333-4333-8333-333333333333',
            'payload' => ['type' => 'unknown', 'id' => '33333333-3333-4333-8333-333333333333'],
            'status' => DisplayFrame::Pending,
        ]);

        app(DisplayWebSocketServer::class)->refreshConnections([$connection]);

        $this->assertSame(DisplayFrame::Pending, $frame->fresh()->status);
        $this->assertSame(DisplayFrame::Rejected, $invalid->fresh()->status);
        $this->assertSame('Invalid queued payload', $invalid->fresh()->error_message);
        $this->assertSame([], $this->readAvailableText($client));
    }

    #[Test]
    public function display_ack_marks_the_frame_and_logs_its_id(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $frame = $this->sentFrame($display, '8b0b0d2e-6c0a-4f0e-9b1a-6d5c2a9e3f10');
        $this->captureLogs();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'display.ack',
            'protocol_version' => 1,
            'id' => $frame->frame_id,
        ]);
        $connection->readIncoming();

        $frame->refresh();
        $this->assertSame([], $this->readAvailableText($client));
        $this->assertSame(DisplayFrame::Acknowledged, $frame->status);
        $this->assertSame(now()->getTimestamp(), $frame->acknowledged_at?->getTimestamp());
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertFalse($connection->isClosed());
        $this->assertTrue(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'Display frame acknowledged')
                && str_contains($line, $frame->frame_id)
                && str_contains($line, 'display-01'),
        ));
        $this->assertStringNotContainsString('token-display-01-0123456789abcdef', implode("\n", $this->loggedLines));
    }

    #[Test]
    public function display_ack_for_another_panel_does_not_change_its_frame(): void
    {
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        $other = $this->displayWithToken('display-02', 'token-display-02-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $frame = $this->sentFrame($other, '44444444-4444-4444-8444-444444444444');

        $this->sendJson($client, [
            'type' => 'display.ack',
            'protocol_version' => 1,
            'id' => $frame->frame_id,
        ]);
        $connection->readIncoming();

        $this->assertSame(DisplayFrame::Sent, $frame->fresh()->status);
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function node_error_marks_the_frame_logs_the_message_and_stays_connected(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $frame = $this->sentFrame($display, '55555555-5555-4555-8555-555555555555');
        $this->captureLogs();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'error',
            'protocol_version' => 1,
            'id' => $frame->frame_id,
            'message' => 'Invalid duration',
        ]);
        $connection->readIncoming();

        $frame->refresh();
        $this->assertSame([], $this->readAvailableText($client));
        $this->assertSame(DisplayFrame::Rejected, $frame->status);
        $this->assertSame('Invalid duration', $frame->error_message);
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertFalse($connection->isClosed());
        $this->assertTrue(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'Display frame rejected')
                && str_contains($line, 'Invalid duration')
                && str_contains($line, $frame->frame_id),
        ));
        $this->assertStringNotContainsString('token-display-01-0123456789abcdef', implode("\n", $this->loggedLines));
    }

    #[Test]
    public function node_error_without_an_id_leaves_the_sent_frame_unchanged(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $frame = $this->sentFrame($display, '66666666-6666-4666-8666-666666666666');
        $connectedAt = $display->fresh()->last_seen_at?->getTimestamp();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'error',
            'protocol_version' => 1,
            'message' => 'Invalid pixels',
        ]);
        $connection->readIncoming();

        $this->assertSame(DisplayFrame::Sent, $frame->fresh()->status);
        $this->assertNull($frame->fresh()->error_message);
        $this->assertSame(now()->getTimestamp(), $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertNotSame($connectedAt, now()->getTimestamp());
        $this->assertFalse($connection->isClosed());
    }

    #[Test]
    public function node_error_with_another_protocol_version_is_ignored(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        [$client, $connection] = $this->openSocket();
        $this->readHttp($client);
        $this->authenticate($client, $connection, 'display-01', 'token-display-01-0123456789abcdef');
        $frame = $this->sentFrame($display, '77777777-7777-4777-8777-777777777777');
        $connectedAt = $display->fresh()->last_seen_at?->getTimestamp();
        $this->captureLogs();

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'error',
            'protocol_version' => 2,
            'id' => $frame->frame_id,
            'message' => 'Invalid duration',
        ]);
        $connection->readIncoming();

        $this->assertSame(DisplayFrame::Sent, $frame->fresh()->status);
        $this->assertSame($connectedAt, $display->fresh()->last_seen_at?->getTimestamp());
        $this->assertFalse($connection->isClosed());
        $this->assertFalse(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'Display frame rejected'),
        ));
    }

    #[Test]
    public function upgrade_rejects_a_path_other_than_the_display_socket(): void
    {
        [$client, $connection] = $this->openSocket(requestPath: '/api/user');

        $this->assertNull($connection);
        $this->assertStringContainsString('HTTP/1.1 404 Not Found', $this->readHttp($client));
    }

    /**
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    private function sampleFrame(string $id): array
    {
        return [
            'type' => 'display',
            'protocol_version' => 1,
            'id' => $id,
            'mode' => 'DISPLAY',
            'duration' => 30,
            'width' => 64,
            'height' => 32,
            'pixels' => [
                [1, 0, '#FF0000'],
            ],
        ];
    }

    private function sentFrame(Display $display, string $id): DisplayFrame
    {
        return DisplayFrame::query()->create([
            'display_id' => $display->id,
            'frame_id' => $id,
            'payload' => $this->sampleFrame($id),
            'status' => DisplayFrame::Sent,
            'sent_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function hello(string $identifier, string $token, array $extra = []): array
    {
        return [
            'type' => 'hello',
            'protocol_version' => 1,
            'identifier' => $identifier,
            'token' => $token,
            ...$extra,
        ];
    }

    private function displayWithToken(string $identifier, string $plainText, bool $enabled = true): Display
    {
        $display = Display::factory()->create([
            'name' => 'Panneau',
            'identifier' => $identifier,
            'enabled' => $enabled,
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
    private function openSocket(string $requestPath = '/ws'): array
    {
        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($sockets);

        [$server, $client] = $sockets;
        stream_set_blocking($server, true);
        stream_set_blocking($client, true);

        fwrite($client, implode("\r\n", [
            "GET {$requestPath} HTTP/1.1",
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
     * @param  array<string, mixed>  $message
     * @param  resource  $client
     */
    private function sendJson($client, array $message): void
    {
        fwrite($client, WebSocketFrame::encode(
            WebSocketFrame::OpcodeText,
            (string) json_encode($message, JSON_THROW_ON_ERROR),
            masked: true,
            maskKey: 'mask',
        ));
        fflush($client);
    }

    /**
     * @param  resource  $client
     */
    private function authenticate($client, WebSocketConnection $connection, string $identifier, string $token): void
    {
        $this->sendJson($client, $this->hello($identifier, $token));
        $connection->readIncoming();
        $this->readTextMessages($client);
    }

    private string $httpResponse = '';

    /**
     * @param  resource  $client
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

        $this->httpResponse = $data;

        return $data;
    }

    private function readStoredHttp(): string
    {
        return $this->httpResponse;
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
     * @param  resource  $client
     * @return list<array<string, mixed>>
     */
    private function readAvailableText($client): array
    {
        stream_set_blocking($client, false);
        $buffer = '';

        while (is_string($chunk = fread($client, 65536)) && $chunk !== '') {
            $buffer .= $chunk;
        }

        return $this->textMessages($buffer);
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

    private function captureLogs(): void
    {
        $this->loggedLines = [];

        Log::listen(function (MessageLogged $event): void {
            $this->loggedLines[] = $event->message.' '.json_encode($event->context, JSON_THROW_ON_ERROR);
        });
    }
}
