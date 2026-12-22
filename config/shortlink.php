<?php

return [

    'api' => [
        // Requests per minute for one API key.
        'per_minute' => (int) env('SHORTLINK_API_PER_MINUTE', 60),
        // Links per page in GET /api/v1/links.
        'per_page' => 50,
    ],

    'bulk' => [
        // Data rows per CSV file, and the largest file accepted, in kilobytes.
        'max_rows' => 500,
        'max_kilobytes' => 1024,
    ],

    'domains' => [
        // The address a branded domain's CNAME (or A record) should point at.
        // Shown on the Domains screen. Defaults to the host in APP_URL.
        'target' => env('SHORTLINK_DOMAIN_TARGET'),
    ],

];
