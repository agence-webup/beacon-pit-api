<?php

namespace Tests\Unit;

use App\Support\Display\DisplayConnectionGate;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DisplayConnectionGateTest extends TestCase
{
    private const Request = "GET /ws HTTP/1.1\r\nHost: localhost\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\nSec-WebSocket-Version: 13\r\n\r\n";

    /** @var list<resource> */
    private array $held = [];

    #[Test]
    public function a_peer_that_sends_nothing_does_not_block_and_is_dropped_after_the_handshake_timeout(): void
    {
        $gate = $this->gate();
        [$peer, $client] = $this->socketPair();

        $this->assertTrue($gate->admit($peer, '10.0.0.1', 100.0, []));

        $startedAt = microtime(true);
        $upgraded = $gate->advance([$peer], 101.0);
        $this->assertLessThan(0.5, microtime(true) - $startedAt, 'advance() must never wait for a silent peer');
        $this->assertSame([], $upgraded);
        $this->assertSame(1, $gate->pendingCount());

        $gate->advance([], 105.5);

        $this->assertSame(0, $gate->pendingCount());
        $this->assertFalse(is_resource($peer));
    }

    #[Test]
    public function a_silent_peer_does_not_delay_a_panel_that_connects_after_it(): void
    {
        $gate = $this->gate();
        [$silentPeer] = $this->socketPair();
        [$panelPeer, $panelClient] = $this->socketPair();

        $gate->admit($silentPeer, '10.0.0.1', 100.0, []);
        $gate->admit($panelPeer, '10.0.0.2', 100.0, []);
        fwrite($panelClient, self::Request);

        $upgraded = $gate->advance([$panelPeer], 100.1);

        $this->assertCount(1, $upgraded);
        $this->assertSame('10.0.0.2', $upgraded[0]->peerIp());
        $this->assertStringContainsString('101 Switching Protocols', (string) fread($panelClient, 1024));
        $this->assertSame(1, $gate->pendingCount());
    }

    #[Test]
    public function a_request_arriving_in_pieces_is_upgraded_once_complete(): void
    {
        $gate = $this->gate();
        [$peer, $client] = $this->socketPair();
        $gate->admit($peer, '10.0.0.1', 100.0, []);

        fwrite($client, substr(self::Request, 0, 40));
        $this->assertSame([], $gate->advance([$peer], 100.5));
        $this->assertSame(1, $gate->pendingCount());

        fwrite($client, substr(self::Request, 40));
        $upgraded = $gate->advance([$peer], 101.0);

        $this->assertCount(1, $upgraded);
        $this->assertSame(0, $gate->pendingCount());
    }

    #[Test]
    public function a_bad_request_is_refused_and_closed(): void
    {
        $gate = $this->gate();
        [$peer, $client] = $this->socketPair();
        $gate->admit($peer, '10.0.0.1', 100.0, []);

        fwrite($client, str_replace('GET /ws', 'GET /other', self::Request));

        $this->assertSame([], $gate->advance([$peer], 100.1));
        $this->assertSame(0, $gate->pendingCount());
        $this->assertStringContainsString('404 Not Found', (string) fread($client, 1024));
        $this->assertFalse(is_resource($peer));
    }

    #[Test]
    public function a_peer_that_hangs_up_or_floods_headers_is_dropped(): void
    {
        $gate = $this->gate();
        [$gone, $goneClient] = $this->socketPair();
        [$flood, $floodClient] = $this->socketPair();
        $gate->admit($gone, '10.0.0.1', 100.0, []);
        $gate->admit($flood, '10.0.0.2', 100.0, []);

        fclose($goneClient);
        stream_set_blocking($floodClient, true);

        for ($i = 0; $i < 12; $i++) {
            @fwrite($floodClient, str_repeat('a', 2048));
            $gate->advance([$flood], 100.1);
        }

        $gate->advance([$gone], 100.1);

        $this->assertSame(0, $gate->pendingCount());
    }

    #[Test]
    public function an_unauthenticated_socket_is_closed_after_the_authentication_timeout(): void
    {
        $gate = $this->gate();
        [$peer, $client] = $this->socketPair();
        $gate->admit($peer, '10.0.0.1', 100.0, []);
        fwrite($client, self::Request);
        $connection = $gate->advance([$peer], 100.0)[0];

        $gate->dropUnauthenticated([$connection], 109.0);
        $this->assertFalse($connection->isClosed());

        $gate->dropUnauthenticated([$connection], 110.5);
        $this->assertTrue($connection->isClosed());
    }

    #[Test]
    public function the_total_number_of_connections_is_capped(): void
    {
        $gate = $this->gate(maxConnections: 2);
        [$first] = $this->socketPair();
        [$second] = $this->socketPair();
        [$third] = $this->socketPair();

        $this->assertTrue($gate->admit($first, '10.0.0.1', 100.0, []));
        $this->assertTrue($gate->admit($second, '10.0.0.2', 100.0, []));
        $this->assertFalse($gate->admit($third, '10.0.0.3', 100.0, []));
        $this->assertFalse(is_resource($third));
        $this->assertSame(2, $gate->pendingCount());
    }

    #[Test]
    public function one_address_cannot_hold_more_unauthenticated_sockets_than_the_cap_but_others_can_connect(): void
    {
        $gate = $this->gate(maxUnauthenticatedPerIp: 2);

        foreach (range(1, 2) as $ignored) {
            [$peer] = $this->socketPair();
            $this->assertTrue($gate->admit($peer, '10.0.0.9', 100.0, []));
        }

        [$tooMany] = $this->socketPair();
        [$otherAddress] = $this->socketPair();

        $this->assertFalse($gate->admit($tooMany, '10.0.0.9', 100.0, []));
        $this->assertTrue($gate->admit($otherAddress, '10.0.0.10', 100.0, []));
    }

    #[Test]
    public function an_open_unauthenticated_socket_counts_against_its_address_too(): void
    {
        $gate = $this->gate(maxUnauthenticatedPerIp: 1);
        [$peer, $client] = $this->socketPair();
        $gate->admit($peer, '10.0.0.9', 100.0, []);
        fwrite($client, self::Request);
        $open = $gate->advance([$peer], 100.0);

        [$another] = $this->socketPair();

        $this->assertFalse($gate->admit($another, '10.0.0.9', 100.5, $open));
    }

    private function gate(int $maxConnections = 100, int $maxUnauthenticatedPerIp = 10): DisplayConnectionGate
    {
        return new DisplayConnectionGate('/ws', [
            'max_connections' => $maxConnections,
            'max_unauthenticated_per_ip' => $maxUnauthenticatedPerIp,
            'handshake_timeout' => 5.0,
            'auth_timeout' => 10.0,
        ]);
    }

    /**
     * @return array{0: resource, 1: resource}
     */
    private function socketPair(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($pair);
        $this->held[] = $pair[1];

        return $pair;
    }
}
