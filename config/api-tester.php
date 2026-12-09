<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('API_TESTER_ENABLED', false),
    'path' => env('API_TESTER_PATH', 'laravel-api-tester'),
    'password' => env('API_TESTER_PASSWORD', ''),
    'admin_ability' => env('API_TESTER_ADMIN_ABILITY'),
    'base_url' => env('API_TESTER_BASE_URL'),
];
