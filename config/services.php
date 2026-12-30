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

    'topify' => [
        'base_url' => env('TOPIFY_BASE_URL', 'https://apipay.topify.ng'),
        'public_key' => env('TOPIFY_PUBLIC_KEY'),
        'secret_key' => env('TOPIFY_SECRET_KEY'),
        'webhook_secret' => env('TOPIFY_WEBHOOK_SECRET'),
        'mode' => env('TOPIFY_MODE', 'sandbox'),
    ],

    'paystack' => [
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
        'mode' => env('PAYSTACK_MODE', 'sandbox'),
    ],

    'manual' => [
        'config' => [
            'bank_name' => env('MANUAL_BANK_NAME'),
            'account_number' => env('MANUAL_BANK_ACCOUNT_NUMBER'),
            'account_name' => env('MANUAL_BANK_ACCOUNT_NAME'),
            'instructions' => env('MANUAL_BANK_INSTRUCTIONS'),
        ],
    ],

];
