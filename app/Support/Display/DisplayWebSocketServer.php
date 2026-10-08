<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayEvent;
use Illuminate\Support\Facades\Log;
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
                'backlog' => 128,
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

        $gate = DisplayConnectionGate::fromConfig();
        $clients = [];

        while (true) {
            $read = [$server, ...$gate->streams()];

            foreach ($clients as $client) {
                $read[] = $client->stream();
            }

            $write = null;
            $except = null;

            if (@stream_select($read, $write, $except, 1) === false) {
                continue;
            }

            $now = microtime(true);

            if (in_array($server, $read, true)) {
                // Never blocks: a peer only gets a place in the gate, its request is read as it arrives.
                for ($accepted = 0; $accepted < 64; $accepted++) {
                    $peer = @stream_socket_accept($server, 0, $peerName);

                    if (! is_resource($peer)) {
                        break;
                    }

                    $gate->admit($peer, self::addressOf((string) $peerName), $now, $clients);
                }
            }

            foreach ($gate->advance($read, $now) as $connection) {
                $clients[] = $connection;
            }

            foreach ($clients as $client) {
                if ($client->isClosed()) {
                    continue;
                }

                if (in_array($client->stream(), $read, true)) {
                    $client->readIncoming();
                }

                if ($client->takeAuthenticationFailure() && $gate->recordFailure($client->clientIp(), $now)) {
                    Log::warning('Display WebSocket: address banned after repeated refused authentications', ['ip' => $client->clientIp()]);
                }

                if (! $client->isClosed()) {
                    $client->sendApplicationPingIfDue($pingInterval, $now);
                }
            }

            $gate->dropUnauthenticated($clients, $now);
            $gate->prune($now);

            $clients = $this->refreshConnections($clients);
        }
    }

    /**
     * The IP address of a "ip:port" or "[ipv6]:port" peer name.
     */
    private static function addressOf(string $peerName): string
    {
        $colon = strrpos($peerName, ':');
        $address = $colon === false ? $peerName : substr($peerName, 0, $colon);

        return trim($address, '[]');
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
