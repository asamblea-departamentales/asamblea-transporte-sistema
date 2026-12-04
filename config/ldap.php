<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default LDAP Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the LDAP connections below you wish
    | to use as your default connection for all LDAP operations. Of
    | course you may add as many connections you'd like below.
    |
    */

    'default' => env('LDAP_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | LDAP Enabled
    |--------------------------------------------------------------------------
    |
    | Activa o desactiva la autenticacion contra el directorio activo.
    | Se lee desde la configuracion (no con env() en tiempo de ejecucion) para
    | que siga funcionando despues de ejecutar `php artisan config:cache`.
    |
    */

    'enabled' => filter_var(env('LDAP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | LDAP NetBIOS Domain Prefix
    |--------------------------------------------------------------------------
    |
    | Prefijo de dominio usado al autenticar (ej. ASAMBLEA\usuario).
    | Se lee desde config() para sobrevivir a `php artisan config:cache`.
    |
    */

    'domain' => env('LDAP_DOMAIN', 'ASAMBLEA'),

    /*
    |--------------------------------------------------------------------------
    | LDAP Connections
    |--------------------------------------------------------------------------
    |
    | Below you may configure each LDAP connection your application requires
    | access to. Be sure to include a valid base DN - otherwise you may
    | not receive any results when performing LDAP search operations.
    |
    */

    'connections' => [

        'default' => [
            'hosts' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('LDAP_HOSTS', ''))
            ))),
            'username' => env('LDAP_USERNAME'),
            'password' => env('LDAP_PASSWORD'),
            'port' => (int) env('LDAP_PORT', 389),
            'base_dn' => env('LDAP_BASE_DN', 'OU=Empleados,DC=asamblea,DC=gob,DC=sv'),
            'timeout' => 5,
            'version' => 3,
            'follow_referrals' => false,
            'use_tls' => filter_var(env('LDAP_TLS', false), FILTER_VALIDATE_BOOLEAN),
            'use_starttls' => filter_var(env('LDAP_STARTTLS', false), FILTER_VALIDATE_BOOLEAN),
            'use_sasl' => filter_var(env('LDAP_SASL', false), FILTER_VALIDATE_BOOLEAN),
            'sasl_options' => [
                // 'mech' => 'GSSAPI',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | LDAP Logging
    |--------------------------------------------------------------------------
    |
    | When LDAP logging is enabled, all LDAP search and authentication
    | operations are logged using the default application logging
    | driver. This can assist in debugging issues and more.
    |
    */

    'logging' => [
        'enabled' => env('LDAP_LOGGING', true),
        'channel' => env('LOG_CHANNEL', 'stack'),
        'level' => env('LOG_LEVEL', 'info'),
    ],

    /*
    |--------------------------------------------------------------------------
    | LDAP Cache
    |--------------------------------------------------------------------------
    |
    | LDAP caching enables the ability of caching search results using the
    | query builder. This is great for running expensive operations that
    | may take many seconds to complete, such as a pagination request.
    |
    */

    'cache' => [
        'enabled' => env('LDAP_CACHE', false),
        'driver' => env('CACHE_DRIVER', 'file'),
    ],

];
