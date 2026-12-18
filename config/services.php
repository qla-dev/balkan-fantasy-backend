<?php

return [

    'google' => [
        'client_id' => env('GOOGLE_WEB_CLIENT_ID', '1079190944329-pfr1qgp581tgugqgkq17dotrf4uek69q.apps.googleusercontent.com'),
    ],
    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID', 'fantasy.qla.dev'),
        'web_client_id' => env('APPLE_WEB_CLIENT_ID', 'fantasy.web.qla.dev'),
    ],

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

];
