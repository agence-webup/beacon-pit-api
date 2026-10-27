<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openweather' => [
        'key' => env('OPENWEATHER_API_KEY'),
        'city' => env('OPENWEATHER_CITY', 'Troyes,FR'),
        'country' => env('OPENWEATHER_COUNTRY', 'FR'),
        'cache_seconds' => (int) env('OPENWEATHER_CACHE_SECONDS', 600),
        'timeout_seconds' => (int) env('OPENWEATHER_TIMEOUT_SECONDS', 3),
        // While OpenWeather fails, the last reading is shown for this long after it was read (0: never).
        'max_stale_seconds' => (int) env('OPENWEATHER_MAX_STALE_SECONDS', 3600),
    ],

];
