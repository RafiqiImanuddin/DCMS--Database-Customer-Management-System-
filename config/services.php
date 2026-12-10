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

    'whatsapp' => [
        'webhook_url' => env('WHATSAPP_WEBHOOK_URL'),
    ],

    'watzap' => [
        'api_key' => env('WATZAP_API_KEY'),
        'number_key' => env('WATZAP_NUMBER_KEY'),
        'base_url' => env('WATZAP_BASE_URL', 'https://api.watzap.id/v1'),
        'web_url' => env('WATZAP_WEB_URL', 'https://watzap.chat'),
    ],

    'baileys' => [
        'url' => env('BAILEYS_BOT_URL', 'https://dcms-baileys-bot.onrender.com'),
        'api_key' => env('BAILEYS_BOT_API_KEY', 'dcms2026'),
        'enabled' => env('BAILEYS_BOT_ENABLED', true),
    ],

    'gadgetmart_template' => [
        'base_url' => env('GADGETMART_TEMPLATE_URL', 'https://template.gadgetmart.workers.dev'),
        'api_key' => env('GADGETMART_TEMPLATE_API_KEY'),
    ],

];
