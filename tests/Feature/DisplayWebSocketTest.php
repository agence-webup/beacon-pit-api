<?php

namespace Tests\Feature;

use App\Models\Display;
use App\Support\Display\WebSocketConnection;
use App\Support\Display\WebSocketFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayWebSocketTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function hello_returns_ack_and_marks_only_that_display_seen(): void
    {
        $this->freezeTime();
        $display = $this->displayWithToken('display-01', 'token-display-01-0123456789abcdef');
        $other = $this->displayWithToken('display-02', 'token-display-02-0123456789abcdef');
        $logged = $this->captureLogs();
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
        $this->assertStringNotContainsString('token-display-01-0123456789abcdef', implode("\n", $logged));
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
        $logged = $this->captureLogs();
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
        $this->assertStringNotContainsString('wrong-token-0123456789abcdefghij', implode("\n", $logged));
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

        $this->travel(2)->minutes();
        $this->sendJson($client, [
            'type' => 'display.ack',
            'protocol_version' => 1,
        ]);
        $connection->readIncoming();

        $this->assertSame($connectedAt, $display->fresh()->last_seen_at?->getTimestamp());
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
    public function upgrade_rejects_a_path_other_than_the_display_socket(): void
    {
        [$client, $connection] = $this->openSocket(requestPath: '/api/user');

        $this->assertNull($connection);
        $this->assertStringContainsString('HTTP/1.1 404 Not Found', $this->readHttp($client));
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

    /**
     * @return list<string>
     */
    private function captureLogs(): array
    {
        $logged = [];

        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.' '.json_encode($event->context, JSON_THROW_ON_ERROR);
        });

        return $logged;
    }
}
