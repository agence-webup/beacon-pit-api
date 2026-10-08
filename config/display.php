<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Display WebSocket
    |--------------------------------------------------------------------------
    |
    | The Raspberry Pi opens this socket. Laravel never dials the device.
    | The path and message shapes match beaconpit-node protocol v1.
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

    /*
    |--------------------------------------------------------------------------
    | Image module
    |--------------------------------------------------------------------------
    |
    | The storage disk holding the images of the Image module, and the folder
    | the admin uploads them to.
    |
    */

    'image_disk' => env('DISPLAY_IMAGE_DISK', 'local'),

    'image_directory' => 'display-images',

    'event_retention_days' => (int) env('DISPLAY_EVENT_RETENTION_DAYS', 30),

    'history_retention_days' => (int) env('DISPLAY_HISTORY_RETENTION_DAYS', 90),

    'websocket' => [
        'host' => env('DISPLAY_WS_HOST', '0.0.0.0'),
        'port' => (int) env('DISPLAY_WS_PORT', 8080),
        'path' => env('DISPLAY_WS_PATH', '/ws'),
        'ping_interval' => (int) env('DISPLAY_WS_PING_INTERVAL', 30),

        // Caps against connections that never become a panel: sockets open at once, sockets of one address that
        // did not authenticate yet, and the seconds allowed to send the upgrade request and then to authenticate.
        'max_connections' => (int) env('DISPLAY_WS_MAX_CONNECTIONS', 256),
        'max_unauthenticated_per_ip' => (int) env('DISPLAY_WS_MAX_UNAUTHENTICATED_PER_IP', 10),
        'handshake_timeout' => (float) env('DISPLAY_WS_HANDSHAKE_TIMEOUT', 5),
        'auth_timeout' => (float) env('DISPLAY_WS_AUTH_TIMEOUT', 10),
    ],

];
