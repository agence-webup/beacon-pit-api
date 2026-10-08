<?php

namespace App\Support\Display;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Keeps the display WebSocket server from being tied up, or its tokens guessed, by connections that never become
 * a panel.
 *
 * Every accepted socket first waits, without blocking, for its upgrade request ({@see PendingHandshake}), then
 * has a short time to authenticate. The number of open sockets is capped, and so is the number of sockets
 * from one address that have not authenticated yet. An address that keeps sending refused credentials is
 * banned for a while.
 */
final class DisplayConnectionGate
{
    /** @var list<PendingHandshake> */
    private array $pending = [];

    /** @var array<string, list<float>> Times of the refused authentications of each address. */
    private array $failures = [];

    /** @var array<string, float> End of the ban of each banned address. */
    private array $bans = [];

    /**
     * @param  array{max_connections: int, max_unauthenticated_per_ip: int, handshake_timeout: float, auth_timeout: float, max_auth_failures: int, auth_failure_window: float, ban_seconds: float, trusted_proxies: list<string>}  $limits
     */
    public function __construct(
        private readonly string $path,
        private readonly array $limits,
    ) {}

    public static function fromConfig(): self
    {
        return new self((string) config('display.websocket.path'), [
            'max_connections' => max(1, (int) config('display.websocket.max_connections')),
            'max_unauthenticated_per_ip' => max(1, (int) config('display.websocket.max_unauthenticated_per_ip')),
            'handshake_timeout' => max(1.0, (float) config('display.websocket.handshake_timeout')),
            'auth_timeout' => max(1.0, (float) config('display.websocket.auth_timeout')),
            'max_auth_failures' => max(1, (int) config('display.websocket.max_auth_failures')),
            'auth_failure_window' => max(1.0, (float) config('display.websocket.auth_failure_window')),
            'ban_seconds' => max(1.0, (float) config('display.websocket.ban_seconds')),
            'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) config('display.websocket.trusted_proxies'))))),
        ]);
    }

    /**
     * Takes a socket just accepted, or closes it when the server is full or the address already holds too many
     * sockets that did not authenticate.
     *
     * @param  resource  $peer
     * @param  list<WebSocketConnection>  $clients
     */
    public function admit($peer, string $peerIp, float $now, array $clients): bool
    {
        // Behind a trusted reverse proxy every panel shares its address: only the total and the bans of the real
        // address, known once the request is read, can apply.
        $behindProxy = $this->isTrustedProxy($peerIp);
        $unauthenticated = count(array_filter($this->pending, fn (PendingHandshake $p): bool => $p->peerIp() === $peerIp))
            + count(array_filter($clients, fn (WebSocketConnection $c): bool => ! $c->isClosed() && ! $c->isAuthenticated() && $c->clientIp() === $peerIp));

        if (count($this->pending) + count($clients) >= $this->limits['max_connections']
            || (! $behindProxy && ($this->isBanned($peerIp, $now) || $unauthenticated >= $this->limits['max_unauthenticated_per_ip']))) {
            fclose($peer);

            return false;
        }

        $this->pending[] = new PendingHandshake($peer, $peerIp, $now);

        return true;
    }

    /**
     * @return list<resource>
     */
    public function streams(): array
    {
        return array_map(fn (PendingHandshake $p) => $p->stream(), $this->pending);
    }

    public function pendingCount(): int
    {
        return count($this->pending);
    }

    /**
     * Advances the pending handshakes whose socket is readable and drops the ones that took too long.
     *
     * @param  list<resource>  $readable
     * @return list<WebSocketConnection> The sockets that just became WebSocket connections.
     */
    public function advance(array $readable, float $now): array
    {
        $upgraded = [];
        $stillPending = [];

        foreach ($this->pending as $handshake) {
            $head = in_array($handshake->stream(), $readable, true) ? $handshake->read() : null;

            if ($head === false) {
                $handshake->close();

                continue;
            }

            if ($head === null) {
                if ($handshake->isOlderThan($this->limits['handshake_timeout'], $now)) {
                    $handshake->close();
                } else {
                    $stillPending[] = $handshake;
                }

                continue;
            }

            $connection = WebSocketConnection::upgrade($handshake->stream(), $head, $this->path, $handshake->peerIp(), $now, $this->limits['trusted_proxies']);

            if ($connection !== null && $this->isBanned($connection->clientIp(), $now)) {
                $connection->close();
            } elseif ($connection !== null) {
                $upgraded[] = $connection;
            } else {
                $handshake->close();
            }
        }

        $this->pending = $stillPending;

        return $upgraded;
    }

    /**
     * Closes the sockets that stayed unauthenticated for too long.
     *
     * @param  list<WebSocketConnection>  $clients
     */
    public function dropUnauthenticated(array $clients, float $now): void
    {
        foreach ($clients as $client) {
            if (! $client->isClosed() && ! $client->isAuthenticated() && $client->isOlderThan($this->limits['auth_timeout'], $now)) {
                $client->close();
            }
        }
    }

    /**
     * Notes a refused authentication.
     *
     * @return bool Whether the address has just been banned.
     */
    public function recordFailure(string $ip, float $now): bool
    {
        if ($ip === '' || $this->isBanned($ip, $now)) {
            return false;
        }

        $recent = array_values(array_filter(
            $this->failures[$ip] ?? [],
            fn (float $at): bool => ($now - $at) <= $this->limits['auth_failure_window'],
        ));
        $recent[] = $now;

        if (count($recent) < $this->limits['max_auth_failures']) {
            $this->failures[$ip] = $recent;

            return false;
        }

        unset($this->failures[$ip]);
        $this->bans[$ip] = $now + $this->limits['ban_seconds'];

        return true;
    }

    public function isBanned(string $ip, float $now): bool
    {
        return isset($this->bans[$ip]) && $this->bans[$ip] > $now;
    }

    /**
     * Forgets the old failures and the ended bans so the memory of a long-running server stays small.
     */
    public function prune(float $now): void
    {
        $this->bans = array_filter($this->bans, fn (float $until): bool => $until > $now);

        foreach ($this->failures as $ip => $times) {
            if (($now - end($times)) > $this->limits['auth_failure_window']) {
                unset($this->failures[$ip]);
            }
        }
    }

    private function isTrustedProxy(string $ip): bool
    {
        return $this->limits['trusted_proxies'] !== [] && IpUtils::checkIp($ip, $this->limits['trusted_proxies']);
    }
}
