<?php

$envOrigins = array_values(array_filter(array_map(
    'trim',
    array_merge(
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
        [
            (string) env('FRONTEND_URL', ''),
            (string) env('FRONTEND_MOTORISTAS_URL', ''),
        ]
    )
)));

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_merge([
        'https://asamblea-transporte.vercel.app',
        'https://asamble-transporte-motorista.vercel.app',
        'https://asamblea-transporte-sistema.vercel.app',
        'https://transporte-front-six.vercel.app',
    ], $envOrigins))),

    'allowed_origins_patterns' => [
        '/^https?:\/\/localhost(:\d+)?$/',
        '/^https?:\/\/127\.0\.0\.1(:\d+)?$/',
        '/^https:\/\/asamblea-transporte.*\.vercel\.app$/',
        '/^https:\/\/([a-z0-9-]+\.)?asamblea\.gob\.sv$/',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => false, // ✅ ya no cookies
];
