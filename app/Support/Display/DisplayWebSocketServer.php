<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayEvent;
use RuntimeException;

/**
 * Accepts Raspberry connections, keeps each protocol v1 session open,
 * and delivers queued display frames to the authenticated panel.
 */
final class DisplayWebSocketServer
{
    public function __construct(
        private DisplayConnectionRegistry $connections,
        private DisplayFrameDispatcher $frames,
        private DisplayStreamRefresher $streams,
        private DisplayBrightness $brightness,
        private DisplayAlertOverlay $alerts,
        private DisplayEventLog $events,
    ) {}

    public function listen(string $host, int $port, string $path, int $pingInterval): void
    {
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException("Display WebSocket port [{$port}] is invalid.");
        }

        $context = stream_context_create([
            'socket' => [
                'so_reuseaddr' => true,
                'backlog' => 16,
            ],
        ]);

        $server = stream_socket_server(
            "tcp://{$host}:{$port}",
            $errno,
            $error,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
            $context,
        );

        if ($server === false) {
            throw new RuntimeException("Unable to bind display WebSocket on {$host}:{$port}: {$error}");
        }

        stream_set_blocking($server, false);

        $clients = [];

        while (true) {
            $read = [$server];

            foreach ($clients as $client) {
                $read[] = $client->stream();
            }

            $write = null;
            $except = null;

            if (@stream_select($read, $write, $except, 1) === false) {
                continue;
            }

            if (in_array($server, $read, true)) {
                $peer = @stream_socket_accept($server, 0);

                if (is_resource($peer)) {
                    // The handshake is blocking so a slow client cannot interleave
                    // a partial upgrade with later frames. Few panels connect at once.
                    stream_set_timeout($peer, 5);
                    stream_set_blocking($peer, true);
                    $connection = WebSocketConnection::accept($peer, $path);

                    if ($connection === null) {
                        fclose($peer);
                    } else {
                        stream_set_blocking($peer, false);
                        $clients[] = $connection;
                    }
                }
            }

            $now = microtime(true);

            foreach ($clients as $client) {
                if ($client->isClosed()) {
                    continue;
                }

                if (in_array($client->stream(), $read, true)) {
                    $client->readIncoming();
                }

                if (! $client->isClosed()) {
                    $client->sendApplicationPingIfDue($pingInterval, $now);
                }
            }

            $clients = $this->refreshConnections($clients);
        }
    }

    /**
     * Index authenticated sockets and send any frame waiting for them.
     *
     * @param  list<WebSocketConnection>  $clients
     * @return list<WebSocketConnection>
     */
    public function refreshConnections(array $clients): array
    {
        foreach ($clients as $client) {
            if ($client->isClosed()) {
                $lost = $this->connections->detach($client);

                if ($lost !== null) {
                    $this->events->record($lost, DisplayEvent::Disconnected);
                }

                continue;
            }

            $displayId = $client->displayId();
            $reconnected = $displayId !== null && $this->connections->get($displayId) !== $client;

            $this->connections->sync($client);

            if ($reconnected) {
                $this->events->record($displayId, DisplayEvent::Connected);
            }

            if ($displayId !== null) {
                $this->syncBrightness($displayId, $reconnected);
            }

            if ($reconnected && ! $this->alerts->resend($displayId)) {
                $this->streams->resend($displayId);
            }
        }

        // Alerts first: they decide whether the regular streams may reach the panels.
        $this->alerts->tick();
        $this->streams->refreshDue();

        $open = array_values(array_filter(
            $clients,
            fn (WebSocketConnection $client): bool => ! $client->isClosed(),
        ));

        if ($open !== []) {
            $this->frames->flush();
        }

        return $open;
    }

    private function syncBrightness(int $displayId, bool $reconnected): void
    {
        $display = Display::query()->find($displayId);

        if ($display === null) {
            return;
        }

        if ($reconnected) {
            $this->brightness->resend($display);
        } else {
            $this->brightness->sync($display);
        }
    }
}
