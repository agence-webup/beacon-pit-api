<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Consumption sampling
    |--------------------------------------------------------------------------
    |
    | Consumption pushes are not stored one by one: all pushes of the same sender, place and
    | kind landing in the same slot of `sample_interval` seconds are merged into one sample
    | (averaged for an instantaneous value, last value for a meter index). Totals and averages
    | are computed from the samples. Samples older than `retention_days` are pruned.
    |
    */

    'consumption' => [
        'sample_interval' => (int) env('CONSUMPTION_SAMPLE_INTERVAL', 300),
        'retention_days' => (int) env('CONSUMPTION_RETENTION_DAYS', 400),
    ],

    /*
    |--------------------------------------------------------------------------
    | Domotics module
    |--------------------------------------------------------------------------
    |
    | The panel only shows a home measure (temperature, humidity, consumption) reported in the
    | last `fresh_minutes` minutes: an older value would be a lie, so "--" is shown instead.
    | The panel re-renders the orders and domotics modules every `refresh_seconds`.
    |
    */

    'domotics' => [
        'fresh_minutes' => (int) env('DOMOTICS_FRESH_MINUTES', 30),
        // Temperature and humidity pushes of the same place landing in the same slot of `sample_interval` seconds
        // are merged into one sample of the history (daily, weekly and monthly statistics); pruned after `history_retention_days`.
        'sample_interval' => (int) env('DOMOTICS_SAMPLE_INTERVAL', 300),
        'history_retention_days' => (int) env('DOMOTICS_HISTORY_RETENTION_DAYS', 400),
    ],

    'live_modules_refresh_seconds' => (int) env('LIVE_MODULES_REFRESH_SECONDS', 30),

    /*
    |--------------------------------------------------------------------------
    | API rate limit
    |--------------------------------------------------------------------------
    |
    | Requests per minute accepted on /api/*: per sender key, and per IP address
    | (which also covers requests with unknown keys). Beyond it the API answers 429.
    |
    */

    'rate_limit' => [
        'per_key' => (int) env('API_RATE_LIMIT_PER_KEY', 120),
        'per_ip' => (int) env('API_RATE_LIMIT_PER_IP', 300),
    ],

    /*
    | Resolved alerts are pruned after this many days; active alerts are kept.
    */

    'alert_retention_days' => (int) env('ALERT_RETENTION_DAYS', 90),

    /*
    | Orders are only counted on the panel (today, this week, this month): ones older than this many days are pruned.
    */

    'order_retention_days' => (int) env('ORDER_RETENTION_DAYS', 365),

    /*
    |--------------------------------------------------------------------------
    | Keys
    |--------------------------------------------------------------------------
    |
    | A key expires `key_lifetime_days` after it was issued (0: never), and is then refused with 401 until it is
    | regenerated. When a key is replaced on purpose, the old one may keep working `rotation_grace_minutes` so the
    | sender can switch over without an interruption.
    |
    */

    'key_lifetime_days' => (int) env('SENDER_KEY_LIFETIME_DAYS', 365),

    'rotation_grace_minutes' => (int) env('SENDER_KEY_ROTATION_GRACE_MINUTES', 1440),

    // Days before the expiry from which the admin warns about a key.
    'key_expiry_warning_days' => 30,

];
