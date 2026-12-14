<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy header
    |--------------------------------------------------------------------------
    |
    | enabled: send the header on web responses.
    | report_only: send Content-Security-Policy-Report-Only (violations are
    | reported to the csp.report route but nothing is blocked). Set to false
    | to enforce with Content-Security-Policy.
    |
    */

    'enabled' => (bool) env('CSP_ENABLED', true),

    'report_only' => (bool) env('CSP_REPORT_ONLY', true),

];
