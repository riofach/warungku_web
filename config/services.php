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

    'pakasir' => [
        'slug' => env('PAKASIR_SLUG'),
        'api_key' => env('PAKASIR_API_KEY'),
        'mode' => env('PAKASIR_MODE', 'sandbox'),
        // Pakasir docs hanya menyediakan satu base URL (app.pakasir.com).
        // Mode sandbox vs production adalah project-level setting di dashboard
        // Pakasir, bukan subdomain berbeda. Kedua key dipertahankan agar tetap
        // bisa di-override per-environment jika Pakasir membuka subdomain
        // sandbox di masa depan, tapi default keduanya sama.
        'base_url_sandbox' => env('PAKASIR_BASE_URL_SANDBOX', 'https://app.pakasir.com'),
        'base_url_production' => env('PAKASIR_BASE_URL_PRODUCTION', 'https://app.pakasir.com'),
        'default_method' => env('PAKASIR_DEFAULT_METHOD', 'qris'),
    ],

    'supabase' => [
        'url' => env('SUPABASE_URL'),
        'anon_key' => env('SUPABASE_ANON_KEY'),
    ],
];
