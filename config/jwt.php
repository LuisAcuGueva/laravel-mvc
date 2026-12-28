<?php

return [
    // Sin valor por defecto a propósito: TokenService falla si falta o mide menos de 32 bytes.
    'secret' => env('JWT_SECRET'),
    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),
    'audience' => env('JWT_AUDIENCE', env('APP_URL', 'http://localhost')),
    'access_ttl' => (int) env('JWT_ACCESS_TTL', 900),              // 15 minutos
    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 604800),         // 7 días de inactividad
    'absolute_ttl' => (int) env('JWT_ABSOLUTE_TTL', 2592000),      // 30 días, aunque haya actividad
    'grace_seconds' => (int) env('JWT_GRACE_SECONDS', 20),         // peticiones y pestañas simultáneas
];
