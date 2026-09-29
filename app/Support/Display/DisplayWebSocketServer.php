<?php

namespace App\Support\Display;

use RuntimeException;

/**
 * Accepts Raspberry connections and keeps each protocol v1 session open.
 */
final class DisplayWebSocketServer
{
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

            $clients = array_values(array_filter(
                $clients,
                fn (WebSocketConnection $client): bool => ! $client->isClosed(),
            ));
        }
    }
}
