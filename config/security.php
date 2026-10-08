<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HTTP security headers
    |--------------------------------------------------------------------------
    |
    | Sent on every response by App\Http\Middleware\SecurityHeaders. `csp` is `enforce`, `report-only` (the
    | browser only logs what the policy would block, to diagnose a page that breaks) or `off`. HSTS is only
    | sent on HTTPS requests.
    |
    */

    'headers' => (bool) env('SECURITY_HEADERS', true),

    'csp' => env('SECURITY_CSP', 'enforce'),

    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

];
