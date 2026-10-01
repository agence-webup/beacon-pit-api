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
    | Resolved alerts are pruned after this many days; active alerts are kept.
    */

    'alert_retention_days' => (int) env('ALERT_RETENTION_DAYS', 90),

];
