<?php

/*
 * El sistema y su API comparten dirección, así que ningún otro origen necesita acceso.
 * Las apps nativas no usan CORS. Para autorizar un front en otro dominio, añádelo en
 * CORS_ALLOWED_ORIGINS (separados por comas, con https y sin barra final).
 */
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Refresh-Token', 'X-Request-Id'],
    'exposed_headers' => ['X-New-Access-Token', 'X-New-Refresh-Token', 'X-Request-Id', 'Retry-After'],
    'max_age' => 3600,
    'supports_credentials' => false,
];
