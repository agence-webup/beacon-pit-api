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

    'websocket' => [
        'host' => env('DISPLAY_WS_HOST', '0.0.0.0'),
        'port' => (int) env('DISPLAY_WS_PORT', 8080),
        'path' => env('DISPLAY_WS_PATH', '/ws'),
        'ping_interval' => (int) env('DISPLAY_WS_PING_INTERVAL', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pixel art webhook
    |--------------------------------------------------------------------------
    |
    | The pixel art website pushes its drawings to POST /api/pixel-art with this
    | token as a Bearer token. Without a token the endpoint refuses every call.
    |
    */

    'pixel_art' => [
        'token' => env('PIXEL_ART_TOKEN'),
    ],

];
