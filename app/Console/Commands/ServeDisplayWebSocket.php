<?php

namespace App\Console\Commands;

use App\Support\Display\DisplayWebSocketServer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('display:websocket')]
#[Description('Serve the Raspberry display WebSocket (protocol v1)')]
class ServeDisplayWebSocket extends Command
{
    public function handle(DisplayWebSocketServer $server): int
    {
        $host = (string) config('display.websocket.host');
        $port = (int) config('display.websocket.port');
        $path = (string) config('display.websocket.path');
        $pingInterval = (int) config('display.websocket.ping_interval');

        $this->components->info("Display WebSocket listening on ws://{$host}:{$port}{$path}");

        try {
            $server->listen($host, $port, $path, $pingInterval);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
