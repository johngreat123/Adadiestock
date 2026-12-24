<?php

/*
| Which web addresses may call the API from a browser. The app sends a
| bearer token (no cookies), so credentials are not needed.
|
| Development: empty CORS_ALLOWED_ORIGINS = the Vite dev server origins
| below (the dev server proxies /api, so most requests are same-origin).
| Production: CORS_ALLOWED_ORIGINS=https://your-domain (comma-separated).
*/
$origins = array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))));

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $origins !== [] ? $origins : ['http://localhost:5173', 'https://localhost:5174'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 3600,
    'supports_credentials' => false,
];
