<?php

return [

    'uv_ldap' => [
        'enabled' => env('UV_LDAP_ENABLED', false),
        'uri' => env('UV_LDAP_URI', ''),
        'start_tls' => env('UV_LDAP_START_TLS', true),
        'timeout' => (int) env('UV_LDAP_TIMEOUT', 5),
        'ca_cert' => env('UV_LDAP_CA_CERT'),
        'domains' => array_values(array_filter(array_map(
            static fn (string $dominio): string => mb_strtolower(trim($dominio)),
            explode(',', env('UV_LDAP_DOMAINS', 'uv.mx')),
        ))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
