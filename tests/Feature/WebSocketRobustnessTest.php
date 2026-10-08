<?php

namespace Tests\Feature;

use App\Models\Display;
use App\Support\Display\DisplayConnectionGate;
use App\Support\Display\DisplayWebSocketServer;
use App\Support\Display\DisplayWebSocketSession;
use App\Support\Display\WebSocketConnection;
use App\Support\Display\WebSocketFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * What the display WebSocket server does with bytes nobody should send it: malformed frames, junk, hostile JSON.
 * Whatever arrives, it must neither throw out of the loop, nor spin for ever, nor take the other panels down.
 */
class WebSocketRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private const Request = "GET /ws HTTP/1.1\r\nHost: localhost\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\nSec-WebSocket-Version: 13\r\n\r\n";

    // --- The decoder ---

    /**
     * @return array<string, array{string}>
     */
    public static function malformedFrames(): array
    {
        $mask = 'abcd';

        return [
            '64-bit length with the top bit set (negative once unpacked)' => [chr(0x81).chr(0x80 | 127).pack('J', PHP_INT_MIN + 5).$mask.'xxxx'],
            '64-bit length of the largest integer' => [chr(0x81).chr(0x80 | 127).pack('J', PHP_INT_MAX).$mask.'xxxx'],
            '64-bit length of all ones' => [chr(0x81).chr(0x80 | 127).str_repeat("\xFF", 8).$mask.'xxxx'],
            'payload one byte over the limit' => [chr(0x81).chr(0x80 | 127).pack('J', WebSocketFrame::MaxPayload + 1).$mask],
            'reserved bit RSV1' => [chr(0xC1).chr(0x80 | 1).$mask.'x'],
            'reserved bit RSV2' => [chr(0xA1).chr(0x80 | 1).$mask.'x'],
            'reserved bit RSV3' => [chr(0x91).chr(0x80 | 1).$mask.'x'],
            'ping of 300 bytes' => [chr(0x89).chr(0x80 | 126).pack('n', 300).$mask.str_repeat('x', 300)],
            'fragmented ping' => [chr(0x09).chr(0x80 | 1).$mask.'x'],
            'fragmented close' => [chr(0x08).chr(0x80 | 2).$mask.'xx'],
            'pong of 126 bytes' => [chr(0x8A).chr(0x80 | 126).pack('n', 126).$mask.str_repeat('x', 126)],
        ];
    }

    #[Test]
    #[DataProvider('malformedFrames')]
    public function a_malformed_frame_is_refused_with_an_exception_and_never_decoded(string $bytes): void
    {
        $this->expectException(InvalidArgumentException::class);

        WebSocketFrame::tryDecode($bytes);
    }

    #[Test]
    public function a_frame_that_decodes_always_uses_up_its_bytes(): void
    {
        mt_srand(20261008);

        for ($round = 0; $round < 3000; $round++) {
            $buffer = $this->randomBytes(mt_rand(0, 40));
            $before = strlen($buffer);

            try {
                $frame = WebSocketFrame::tryDecode($buffer);
            } catch (InvalidArgumentException) {
                continue;
            }

            if ($frame !== null) {
                $this->assertLessThan($before, strlen($buffer), 'a decoded frame must consume the buffer (round '.$round.')');
            } else {
                $this->assertSame($before, strlen($buffer), 'an incomplete frame must leave the buffer alone');
            }
        }
    }

    #[Test]
    public function the_largest_legal_control_and_data_frames_still_decode(): void
    {
        $ping = WebSocketFrame::encode(WebSocketFrame::OpcodePing, str_repeat('p', 125), masked: true);
        $text = WebSocketFrame::encode(WebSocketFrame::OpcodeText, str_repeat('t', 70000), masked: true);

        $this->assertSame(125, strlen(WebSocketFrame::tryDecode($ping)['payload']));
        $this->assertSame(70000, strlen(WebSocketFrame::tryDecode($text)['payload']));
    }

    // --- A connection ---

    #[Test]
    public function the_negative_length_frame_that_froze_the_server_closes_the_connection_at_once(): void
    {
        [$connection] = $this->openConnection();

        $this->withinSeconds(3, fn () => $connection->consume(chr(0x89).chr(0x80 | 127).pack('J', PHP_INT_MIN + 5).'abcd'.str_repeat('x', 8)));

        $this->assertTrue($connection->isClosed());
    }

    #[Test]
    public function random_junk_never_throws_nor_spins_and_ends_closed_or_waiting(): void
    {
        mt_srand(8128);

        for ($round = 0; $round < 300; $round++) {
            [$connection] = $this->openConnection();

            $this->withinSeconds(3, function () use ($connection): void {
                foreach (range(1, mt_rand(1, 6)) as $ignored) {
                    $connection->consume($this->randomBytes(mt_rand(1, 200)));
                }
            });

            $connection->shutdown();
            $this->assertTrue($connection->isClosed());
        }
    }

    #[Test]
    public function random_frames_with_valid_headers_and_junk_payloads_never_break_the_connection(): void
    {
        mt_srand(4242);
        $opcodes = [0, 1, 2, 3, 7, 8, 9, 10, 11, 15];

        for ($round = 0; $round < 300; $round++) {
            [$connection] = $this->openConnection();

            $this->withinSeconds(3, function () use ($connection, $opcodes): void {
                foreach (range(1, mt_rand(1, 5)) as $ignored) {
                    $payload = $this->randomBytes(mt_rand(0, 120));
                    $frame = chr((mt_rand(0, 1) ? 0x80 : 0x00) | $opcodes[array_rand($opcodes)]).chr(0x80 | strlen($payload)).'wxyz';
                    $frame .= implode('', array_map(fn (string $byte, int $i): string => $byte ^ 'wxyz'[$i % 4], str_split($payload) ?: [], array_keys(str_split($payload) ?: [])));
                    $connection->consume($frame);
                }
            });

            $connection->shutdown();
        }

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function a_valid_frame_delivered_one_byte_at_a_time_is_understood(): void
    {
        [$connection, $client] = $this->openConnection();
        $frame = WebSocketFrame::encode(WebSocketFrame::OpcodePing, 'hello', masked: true, maskKey: 'abcd');

        foreach (str_split($frame) as $byte) {
            $connection->consume($byte);
        }

        $this->assertFalse($connection->isClosed());
        $this->assertStringContainsString('hello', (string) fread($client, 4096), 'the ping was answered with a pong');
    }

    #[Test]
    public function an_oversized_message_assembled_from_fragments_closes_the_connection(): void
    {
        [$connection] = $this->openConnection();
        $chunk = str_repeat('a', 400000);

        $connection->consume(WebSocketFrame::encode(WebSocketFrame::OpcodeText, $chunk, masked: true, fin: false, maskKey: 'abcd'));
        foreach (range(1, 3) as $ignored) {
            $connection->consume(WebSocketFrame::encode(WebSocketFrame::OpcodeContinuation, $chunk, masked: true, fin: false, maskKey: 'abcd'));
        }

        $this->assertTrue($connection->isClosed());
    }

    #[Test]
    public function a_buffer_that_keeps_growing_without_a_complete_frame_closes_the_connection(): void
    {
        [$connection] = $this->openConnection();

        // The header of a 1 MB frame, then more bytes than that frame can hold: nothing is ever complete.
        $connection->consume(chr(0x81).chr(0x80 | 127).pack('J', WebSocketFrame::MaxPayload).'abcd');
        $connection->consume(str_repeat('x', WebSocketFrame::MaxPayload + 100));

        $this->assertTrue($connection->isClosed());
    }

    // --- The session (the JSON inside the frames) ---

    /**
     * @return array<string, array{mixed}>
     */
    public static function hostileMessages(): array
    {
        return [
            'type is an array' => [['type' => ['hello']]],
            'type is null' => [['type' => null]],
            'type is a number' => [['type' => 1]],
            'hello without credentials' => [['type' => 'hello', 'protocol_version' => 1]],
            'identifier is an array' => [['type' => 'hello', 'protocol_version' => 1, 'identifier' => ['x'], 'token' => 'y']],
            'token is an array' => [['type' => 'hello', 'protocol_version' => 1, 'identifier' => 'x', 'token' => ['y']]],
            'protocol as a string' => [['type' => 'hello', 'protocol_version' => '1', 'identifier' => 'x', 'token' => 'y']],
            'a one megabyte token' => [['type' => 'hello', 'protocol_version' => 1, 'identifier' => 'x', 'token' => str_repeat('t', 1_000_000)]],
            'SQL in the identifier' => [['type' => 'hello', 'protocol_version' => 1, 'identifier' => "x' OR '1'='1", 'token' => 'y']],
            'null bytes' => [['type' => "hello\0", 'protocol_version' => 1, 'identifier' => "a\0b", 'token' => "c\0d"]],
            'a list instead of an object' => [[1, 2, 3]],
            'empty object' => [[]],
        ];
    }

    #[Test]
    #[DataProvider('hostileMessages')]
    public function a_hostile_message_before_authentication_is_refused_without_any_error(array $message): void
    {
        Display::factory()->create(['identifier' => 'x', 'enabled' => true])->generateToken();
        $session = new DisplayWebSocketSession;

        $reply = $session->receive($message);

        $this->assertFalse($session->isAuthenticated());
        $this->assertTrue($reply->close);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function hostileAuthenticatedMessages(): array
    {
        return [
            'ack with an array id' => [['type' => 'display.ack', 'protocol_version' => 1, 'id' => ['x']]],
            'ack with a huge id' => [['type' => 'display.ack', 'protocol_version' => 1, 'id' => str_repeat('i', 500000)]],
            'error with an array message' => [['type' => 'error', 'protocol_version' => 1, 'id' => 'x', 'message' => ['a' => ['b']]]],
            'error with a huge message' => [['type' => 'error', 'protocol_version' => 1, 'id' => 'x', 'message' => str_repeat('m', 500000)]],
            'status with junk' => [['type' => 'status', 'protocol_version' => 1, 'app_version' => ['x'], 'node_version' => 5, 'uptime_seconds' => 'soon', 'last_error' => 'oops']],
            'status with a huge last error' => [['type' => 'status', 'protocol_version' => 1, 'last_error' => ['message' => str_repeat('e', 500000), 'at' => 'yesterday']]],
            'status with a nested array' => [['type' => 'status', 'protocol_version' => 1, 'last_error' => ['message' => ['a' => ['b' => ['c']]]]]],
            'unknown type' => [['type' => 'reboot', 'protocol_version' => 1]],
            'pong with another protocol' => [['type' => 'pong', 'protocol_version' => 99]],
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    #[Test]
    #[DataProvider('hostileAuthenticatedMessages')]
    public function an_authenticated_panel_cannot_break_the_server_with_a_hostile_message(array $message): void
    {
        $display = Display::factory()->create(['identifier' => 'panel-1', 'enabled' => true]);
        $token = $display->generateToken();
        $session = new DisplayWebSocketSession;
        $session->receive(['type' => 'hello', 'protocol_version' => 1, 'identifier' => 'panel-1', 'token' => $token]);
        $this->assertTrue($session->isAuthenticated());

        $session->receive($message);

        $this->assertTrue($session->isAuthenticated(), 'a bad message does not log the panel out');
        $this->assertSame('panel-1', $display->fresh()->identifier);
        $this->assertLessThan(2000, strlen((string) json_encode($display->fresh()->client_status)), 'what a panel reports is stored shortened');
    }

    // --- Many panels at once ---

    #[Test]
    public function a_hundred_panels_stay_connected_and_one_refresh_stays_fast(): void
    {
        $count = 100;
        $panels = [];

        for ($i = 1; $i <= $count; $i++) {
            $display = Display::factory()->create(['identifier' => "load-{$i}", 'enabled' => true]);
            $token = $display->generateToken();
            [$connection, $client] = $this->openConnection();
            $client_ = $client;
            fwrite($client_, WebSocketFrame::encode(WebSocketFrame::OpcodeText, (string) json_encode(['type' => 'hello', 'protocol_version' => 1, 'identifier' => "load-{$i}", 'token' => $token]), masked: true, maskKey: 'abcd'));
            $connection->readIncoming();
            $panels[] = [$connection, $client_];
        }

        $clients = array_map(fn (array $panel): WebSocketConnection => $panel[0], $panels);
        $this->assertCount($count, array_filter($clients, fn (WebSocketConnection $c): bool => $c->isAuthenticated()));

        $server = app(DisplayWebSocketServer::class);
        $startedAt = microtime(true);
        $memoryBefore = memory_get_usage();

        for ($tick = 0; $tick < 10; $tick++) {
            $clients = $server->refreshConnections($clients);
        }

        $elapsed = microtime(true) - $startedAt;

        $this->assertCount($count, $clients);
        $this->assertLessThan(10.0, $elapsed, "10 refreshes of {$count} panels took {$elapsed} s");
        $this->assertLessThan(20 * 1024 * 1024, memory_get_usage() - $memoryBefore, 'the refresh must not leak memory');
        $this->assertCount($count, array_filter($clients, fn (WebSocketConnection $c): bool => ! $c->isClosed()));

        foreach ($panels as [$connection]) {
            $connection->shutdown();
        }
    }

    #[Test]
    public function the_gate_handles_thousands_of_connection_attempts_quickly_and_keeps_its_memory_bounded(): void
    {
        $gate = new DisplayConnectionGate('/ws', [
            'max_connections' => 256,
            'max_unauthenticated_per_ip' => 10,
            'handshake_timeout' => 5.0,
            'auth_timeout' => 10.0,
            'max_auth_failures' => 5,
            'auth_failure_window' => 60.0,
            'ban_seconds' => 300.0,
            'trusted_proxies' => [],
        ]);
        $startedAt = microtime(true);

        for ($i = 0; $i < 5000; $i++) {
            $gate->recordFailure('10.'.intdiv($i, 65000).'.'.intdiv($i % 65000, 255).'.'.($i % 255), 100.0 + $i * 0.001);
        }

        $gate->prune(1000.0);
        $this->assertLessThan(2.0, microtime(true) - $startedAt);

        // The ban and failure books are emptied once their time has passed.
        $reflection = new \ReflectionClass($gate);
        $this->assertSame([], $reflection->getProperty('failures')->getValue($gate));
        $this->assertSame([], $reflection->getProperty('bans')->getValue($gate));
    }

    // --- Helpers ---

    /**
     * @return array{0: WebSocketConnection, 1: resource}
     */
    private function openConnection(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($pair);
        [$server, $client] = $pair;
        stream_set_blocking($client, false);
        fwrite($client, self::Request);

        $connection = WebSocketConnection::accept($server, '/ws');
        $this->assertNotNull($connection);
        stream_set_blocking($server, false);
        fread($client, 4096);

        return [$connection, $client];
    }

    private function randomBytes(int $length): string
    {
        $bytes = '';

        for ($i = 0; $i < $length; $i++) {
            $bytes .= chr(mt_rand(0, 255));
        }

        return $bytes;
    }

    /**
     * Fails the test instead of hanging the whole suite when the code under test never returns.
     */
    private function withinSeconds(int $seconds, callable $code): void
    {
        if (! function_exists('pcntl_alarm')) {
            $code();

            return;
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, function (): never {
            throw new RuntimeException('The code did not return: it is stuck in a loop.');
        });
        pcntl_alarm($seconds);

        try {
            $code();
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
        }
    }
}
