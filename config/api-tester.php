<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('API_TESTER_ENABLED', false),
    'path' => env('API_TESTER_PATH', 'tools/api-tester'),
    'password' => env('API_TESTER_PASSWORD', ''),
    'base_url' => env('API_TESTER_BASE_URL'),
];
