<?php

namespace App\Support\Display;

/**
 * Keeps the display WebSocket server from being tied up by connections that never become a panel.
 *
 * Every accepted socket first waits, without blocking, for its upgrade request ({@see PendingHandshake}), then
 * has a short time to authenticate. The number of open sockets is capped, and so is the number of sockets
 * from one address that have not authenticated yet.
 */
final class DisplayConnectionGate
{
    /** @var list<PendingHandshake> */
    private array $pending = [];

    /**
     * @param  array{max_connections: int, max_unauthenticated_per_ip: int, handshake_timeout: float, auth_timeout: float}  $limits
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
        $unauthenticated = count(array_filter($this->pending, fn (PendingHandshake $p): bool => $p->peerIp() === $peerIp))
            + count(array_filter($clients, fn (WebSocketConnection $c): bool => ! $c->isClosed() && ! $c->isAuthenticated() && $c->peerIp() === $peerIp));

        if (count($this->pending) + count($clients) >= $this->limits['max_connections']
            || $unauthenticated >= $this->limits['max_unauthenticated_per_ip']) {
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

            $connection = WebSocketConnection::upgrade($handshake->stream(), $head, $this->path, $handshake->peerIp(), $now);

            if ($connection !== null) {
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
}
