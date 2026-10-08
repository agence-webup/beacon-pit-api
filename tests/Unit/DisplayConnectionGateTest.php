<?php

namespace Tests\Unit;

use App\Support\Display\DisplayConnectionGate;
use App\Support\Display\WebSocketConnection;
use App\Support\Display\WebSocketFrame;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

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
        $this->assertSame('10.0.0.2', $upgraded[0]->clientIp());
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

    #[Test]
    public function an_address_is_banned_after_repeated_refused_authentications_and_then_refused(): void
    {
        $gate = $this->gate();

        $this->assertFalse($gate->recordFailure('10.0.0.5', 100.0));
        $this->assertFalse($gate->recordFailure('10.0.0.5', 101.0));
        $this->assertTrue($gate->recordFailure('10.0.0.5', 102.0), 'the third failure bans (max_auth_failures = 3)');
        $this->assertTrue($gate->isBanned('10.0.0.5', 103.0));
        $this->assertFalse($gate->isBanned('10.0.0.6', 103.0));

        [$peer] = $this->socketPair();
        [$other] = $this->socketPair();

        $this->assertFalse($gate->admit($peer, '10.0.0.5', 103.0, []));
        $this->assertFalse(is_resource($peer));
        $this->assertTrue($gate->admit($other, '10.0.0.6', 103.0, []));
    }

    #[Test]
    public function the_ban_ends_and_failures_spread_over_time_do_not_add_up(): void
    {
        $gate = $this->gate();

        $gate->recordFailure('10.0.0.5', 100.0);
        $gate->recordFailure('10.0.0.5', 101.0);
        $this->assertFalse($gate->recordFailure('10.0.0.5', 200.0), 'the first two failures are older than the window');

        $gate->recordFailure('10.0.0.7', 100.0);
        $gate->recordFailure('10.0.0.7', 101.0);
        $this->assertTrue($gate->recordFailure('10.0.0.7', 102.0));
        $this->assertTrue($gate->isBanned('10.0.0.7', 401.0));
        $this->assertFalse($gate->isBanned('10.0.0.7', 403.0));

        [$peer] = $this->socketPair();
        $this->assertTrue($gate->admit($peer, '10.0.0.7', 403.0, []));
    }

    #[Test]
    public function a_banned_client_behind_a_trusted_proxy_is_cut_after_the_upgrade_and_others_are_not(): void
    {
        $gate = $this->gate(trustedProxies: ['172.18.0.0/16']);
        $gate->recordFailure('203.0.113.9', 100.0);
        $gate->recordFailure('203.0.113.9', 100.0);
        $gate->recordFailure('203.0.113.9', 100.0);

        [$bannedPeer, $bannedClient] = $this->socketPair();
        [$okPeer, $okClient] = $this->socketPair();
        $this->assertTrue($gate->admit($bannedPeer, '172.18.0.2', 101.0, []), 'the proxy itself is never banned');
        $this->assertTrue($gate->admit($okPeer, '172.18.0.2', 101.0, []));
        fwrite($bannedClient, $this->requestForwardedFor('203.0.113.9'));
        fwrite($okClient, $this->requestForwardedFor('203.0.113.10'));

        $upgraded = $gate->advance([$bannedPeer, $okPeer], 101.0);

        $this->assertCount(1, $upgraded);
        $this->assertSame('203.0.113.10', $upgraded[0]->clientIp());
    }

    #[Test]
    public function only_a_trusted_proxy_may_name_the_client_and_only_by_its_last_forwarded_entry(): void
    {
        $forged = ['x-forwarded-for' => '6.6.6.6, 203.0.113.7'];

        $this->assertSame('203.0.113.7', WebSocketConnection::clientAddress('172.18.0.2', $forged, ['172.18.0.0/16']));
        $this->assertSame('198.51.100.1', WebSocketConnection::clientAddress('198.51.100.1', $forged, ['172.18.0.0/16']), 'not a proxy: header ignored');
        $this->assertSame('198.51.100.1', WebSocketConnection::clientAddress('198.51.100.1', $forged, []));
        $this->assertSame('172.18.0.2', WebSocketConnection::clientAddress('172.18.0.2', ['x-forwarded-for' => 'not-an-ip'], ['172.18.0.2']));
        $this->assertSame('172.18.0.2', WebSocketConnection::clientAddress('172.18.0.2', [], ['172.18.0.2']));
    }

    #[Test]
    public function a_refused_authentication_is_reported_once_by_the_connection(): void
    {
        $gate = $this->gate();
        [$peer, $client] = $this->socketPair();
        $gate->admit($peer, '10.0.0.1', 100.0, []);
        fwrite($client, self::Request);
        $connection = $gate->advance([$peer], 100.0)[0];
        $this->assertFalse($connection->takeAuthenticationFailure());

        fwrite($client, WebSocketFrame::encode(WebSocketFrame::OpcodeText, '{"type":"display.ack","id":"x"}', masked: true, maskKey: 'mask'));
        $connection->readIncoming();

        $this->assertTrue($connection->isClosed());
        $this->assertTrue($connection->takeAuthenticationFailure());
        $this->assertFalse($connection->takeAuthenticationFailure());
    }

    #[Test]
    public function a_socket_that_just_hangs_up_is_not_a_refused_authentication(): void
    {
        $gate = $this->gate();
        [$peer, $client] = $this->socketPair();
        $gate->admit($peer, '10.0.0.1', 100.0, []);
        fwrite($client, self::Request);
        $connection = $gate->advance([$peer], 100.0)[0];

        fclose($client);
        $connection->readIncoming();

        $this->assertTrue($connection->isClosed());
        $this->assertFalse($connection->takeAuthenticationFailure());
    }

    private function requestForwardedFor(string $ip): string
    {
        return str_replace("Host: localhost\r\n", "Host: localhost\r\nX-Forwarded-For: {$ip}\r\n", self::Request);
    }

    /**
     * @param  list<string>  $trustedProxies
     */
    private function gate(int $maxConnections = 100, int $maxUnauthenticatedPerIp = 10, array $trustedProxies = []): DisplayConnectionGate
    {
        return new DisplayConnectionGate('/ws', [
            'max_connections' => $maxConnections,
            'max_unauthenticated_per_ip' => $maxUnauthenticatedPerIp,
            'handshake_timeout' => 5.0,
            'auth_timeout' => 10.0,
            'max_auth_failures' => 3,
            'auth_failure_window' => 60.0,
            'ban_seconds' => 300.0,
            'trusted_proxies' => $trustedProxies,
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
