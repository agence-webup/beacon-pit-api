<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Display WebSocket
    |--------------------------------------------------------------------------
    |
    | The Raspberry Pi opens this socket. Laravel never dials the device.
    | The path and message shapes match led-panel-node protocol v1.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Display history
    |--------------------------------------------------------------------------
    |
    | Every change of what a display shows is kept with its exact image, to be
    | replayed from the admin. Older entries are pruned every day.
    |
    */

    'history_retention_days' => (int) env('DISPLAY_HISTORY_RETENTION_DAYS', 90),

    'websocket' => [
        'host' => env('DISPLAY_WS_HOST', '0.0.0.0'),
        'port' => (int) env('DISPLAY_WS_PORT', 8080),
        'path' => env('DISPLAY_WS_PATH', '/ws'),
        'ping_interval' => (int) env('DISPLAY_WS_PING_INTERVAL', 30),
    ],

];
