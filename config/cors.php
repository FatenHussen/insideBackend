<?php

return [
    /**
     * Staff and customers authenticate with Sanctum bearer tokens only, so the
     * API never relies on cookies: credentials are not allowed cross-origin and
     * no CSRF header is accepted.
     */
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173')),
    ))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Request-ID', 'X-Requested-With'],
    /**
     * Readable by the dashboard script: the correlation id, the file name of
     * a download, the wait after a 429, and the row count and truncation
     * flag of CSV exports.
     */
    'exposed_headers' => ['X-Request-ID', 'Content-Disposition', 'Retry-After', 'X-Export-Row-Count', 'X-Export-Truncated'],
    'max_age' => 600,
    'supports_credentials' => false,
];
