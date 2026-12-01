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

    // Callbook lookup (used by CallbookService for real-time callsign lookups)
    // CALLBOOK_DRIVER: single driver ('hamqth' or 'qrz') or a JSON array for
    // fallback chain, e.g. '["qrz","hamqth"]'. HamQTH is free; QRZ requires
    // an active XML Data subscription.
    'callbook' => [
        'driver' => json_decode(env('CALLBOOK_DRIVER', '"hamqth"'), true),
    ],

    'qrz' => [
        'username' => env('QRZ_USERNAME'),
        'password' => env('QRZ_PASSWORD'),
    ],

    'hamqth' => [
        'username' => env('HAMQTH_USERNAME'),
        'password' => env('HAMQTH_PASSWORD'),
    ],

    // Propagation chat widget ("elmer"). AI_PROVIDER: venice | ollama
    'ai' => [
        'provider' => env('AI_PROVIDER', 'venice'),
        // Max propagation chat messages per user per minute (HTTP 429 above that).
        'chat_per_minute' => (int) env('AI_CHAT_PER_MINUTE', 20),
    ],

    'venice' => [
        'base_url' => env('VENICE_BASE_URL', 'https://api.venice.ai/api/v1'),
        'api_key'  => env('VENICE_API_KEY'),
        'model'    => env('VENICE_MODEL', 'google-gemma-4-31b-it'),
    ],

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'https://ollama.com'),
        'api_key'  => env('OLLAMA_API_KEY'),
        'model'    => env('OLLAMA_CLOUD_MODEL', 'gemma4:31b-cloud'),
    ],

];
