<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // QRZ.com XML data API — used for live callsign lookups in the cockpit.
    // Requires a QRZ account with XML data subscription.
    // Leave empty to fall back to DXCC country name.
    'qrz' => [
        'username' => env('QRZ_USERNAME'),
        'password' => env('QRZ_PASSWORD'),
    ],

    // LoTW signing proxy (tqsl-signing-proxy service)
    // Leave empty to use local tqsl (Docker dev only).
    'lotw_proxy' => [
        'url' => env('LOTW_PROXY_URL'),
        'key' => env('LOTW_PROXY_KEY'),
    ],

];
