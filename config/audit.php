<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | Who did what in the admin: accounts, senders, displays and their keys, configuration, sign-ins. Entries are
    | only ever appended, and pruned every day once older than `retention_days`.
    |
    */

    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),

];
