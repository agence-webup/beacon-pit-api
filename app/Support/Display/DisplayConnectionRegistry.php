<?php

namespace App\Support\Display;

/**
 * Open, authenticated sockets in the display:websocket process, keyed by display id.
 *
 * A second socket for the same panel replaces the previous one.
 */
final class DisplayConnectionRegistry
{
    /** @var array<int, WebSocketConnection> */
    private array $connections = [];

    public function sync(WebSocketConnection $connection): void
    {
        $displayId = $connection->displayId();

        if ($displayId === null || $connection->isClosed()) {
            $this->detach($connection);

            return;
        }

        $this->connections[$displayId] = $connection;
    }

    /**
     * @return int|null The display that just lost its current socket, if this was it (not a replaced old one).
     */
    public function detach(WebSocketConnection $connection): ?int
    {
        $lost = null;

        foreach ($this->connections as $displayId => $current) {
            if ($current === $connection) {
                unset($this->connections[$displayId]);
                $lost = $displayId;
            }
        }

        return $lost;
    }

    public function get(int $displayId): ?WebSocketConnection
    {
        $connection = $this->connections[$displayId] ?? null;

        if ($connection === null || $connection->isClosed() || $connection->displayId() !== $displayId) {
            unset($this->connections[$displayId]);

            return null;
        }

        return $connection;
    }
}
