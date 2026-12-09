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
    // Terminal física Mercado Pago Point (Orders API, modo PDV). No hay pagos en línea.
    'mercadopago_point' => [
        'access_token' => env('MERCADOPAGO_POINT_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_POINT_WEBHOOK_SECRET'),
        'expiration' => env('MERCADOPAGO_POINT_EXPIRATION', 'PT5M'),
        'print_on_terminal' => env('MERCADOPAGO_POINT_PRINT', 'no_ticket'),
    ],

];
