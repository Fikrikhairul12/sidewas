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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'snp_monitoring_drive' => [
        'folder_id' => env('SNP_MONITORING_DRIVE_FOLDER_ID'),
        'client_id' => env('SNP_MONITORING_DRIVE_CLIENT_ID'),
        'client_secret' => env('SNP_MONITORING_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('SNP_MONITORING_DRIVE_REFRESH_TOKEN'),
    ],

    'monev_sbd' => [
        'login_url' => env('MONEV_SBD_LOGIN_URL'),
        'sso_start' => env('MONEV_SBD_SSO_START'),
        'sso_callback' => env('MONEV_SBD_SSO_CALLBACK'),
        'sso_secret' => env('MONEV_SSO_SECRET'),
    ],

];
