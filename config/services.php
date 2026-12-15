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

    'alegra' => [
        'email' => env('ALEGRA_API_EMAIL'),
        'token' => env('ALEGRA_API_TOKEN'),
    ],
    'mercadolibre' => [
        'client_id' => env('ML_CLIENT_ID'),
        'client_secret' => env('ML_CLIENT_SECRET'),
        'redirect_uri' => env('ML_REDIRECT_URI', env('APP_URL').'/integrations/mercadolibre/oauth/callback'),
        'site_id' => env('ML_SITE_ID', 'MLM'),
        'webhook_secret' => env('ML_WEBHOOK_SECRET'),
        'message_max_attempts' => (int) env('ML_MESSAGE_MAX_ATTEMPTS', 5),
        'message_agent_ids' => [
            'MLM' => env('ML_MESSAGE_AGENT_ID_MLM', '3037204279'),
            'MLA' => env('ML_MESSAGE_AGENT_ID_MLA', '3037674934'),
            'MLB' => env('ML_MESSAGE_AGENT_ID_MLB', '3037675074'),
            'MLC' => env('ML_MESSAGE_AGENT_ID_MLC', '3020819166'),
            'MCO' => env('ML_MESSAGE_AGENT_ID_MCO', '3037204123'),
            'MLU' => env('ML_MESSAGE_AGENT_ID_MLU', '3037204685'),
        ],
    ],

    'invoice_portal' => [
        'base_url' => env('INVOICE_PORTAL_BASE_URL', env('APP_URL')),
        'window_hours' => (int) env('INVOICE_PORTAL_WINDOW_HOURS', 72),
    ],

];
