<?php

return [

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

    'launcher' => [
        // Comma separated ECDSA P-256 public keys (base64 SubjectPublicKeyInfo DER), the same as the launcher's SigningKeys.
        // When set, an uploaded launcher release is rejected unless its manifest signature verifies against one of them.
        'update_public_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('LAUNCHER_UPDATE_PUBLIC_KEYS', ''))))),
        // Bearer token the launcher CI uses to publish releases (POST /api/v1/launcher/releases). Unset disables it.
        'publish_token' => env('LAUNCHER_PUBLISH_TOKEN'),
    ],

    'steam' => [
        'baseUrl' => env('STEAM_API_URL'),
        'apiKey' => env('STEAM_API_KEY'),
        'appID' => 555440,

        // Socialite Settings
        'client_id' => null,
        'client_secret' => env('STEAM_API_KEY'),
        'redirect' => '/auth/callback',
        'redirect_launcher' => '/auth/launcherCallback',
        'allowed_hosts' => [
            parse_url(env('APP_URL', null), PHP_URL_HOST),
        ],
    ],
];
