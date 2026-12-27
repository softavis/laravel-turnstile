<?php

declare(strict_types=1);

return [
    'enabled' => env('TURNSTILE_ENABLED', true),
    'site_key' => env('TURNSTILE_SITE_KEY'),
    'secret' => env('TURNSTILE_SECRET'),

    // Omit the variable to leave hostname enforcement to individual rules.
    'expected_hostnames' => env('TURNSTILE_EXPECTED_HOSTNAME', []),
    'forward_ip' => env('TURNSTILE_FORWARD_IP', false),
    'field' => 'cf-turnstile-response',

    // Positive seconds, including the connection phase in the total timeout.
    'timeout' => env('TURNSTILE_TIMEOUT', 5),
    'connect_timeout' => env('TURNSTILE_CONNECT_TIMEOUT', 2),
];
