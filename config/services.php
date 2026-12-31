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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT'),
    ],

    'apple' => [
        'team' => env('APPLE_DEVELOPER_TEAM'),
        'maps_key_id' => env('APPLE_MAPS_KEY_ID'),
        'maps_key' => env('APPLE_MAPS_KEY'),
        'maps_web_token' => env('APPLE_MAPS_WEB_TOKEN'),
    ],

    'tankerkoenig' => [
        'key' => env('TANKERKOENIG_API_KEY'),
        'mobile_api' => env('TANKERKOENIG_MOBILE_API', false),
        'scheduled' => env('TANKERKOENIG_SCHEDULED', false),
    ],

];
