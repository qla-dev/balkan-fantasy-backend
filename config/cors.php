<?php

return [
    'paths' => ['endpoints/auth/*', 'endpoints/fantasy/*'],
    'allowed_methods' => ['GET', 'POST'],
    'allowed_origins' => env('APP_ENV') === 'local' ? ['http://localhost:8081', 'http://127.0.0.1:8081'] : [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type', 'X-CSRF-TOKEN'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => true,
];
