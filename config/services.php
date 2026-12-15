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

    'superfrete' => [
        'base_url' => env('SUPERFRETE_BASE_URL', 'https://sandbox.superfrete.com'),
        'token' => env('SUPERFRETE_TOKEN'),
        'user_agent' => env('SUPERFRETE_USER_AGENT', 'Guinnu Atacadao (allanranier18@gmail.com)'),
        'timeout' => (int) env('SUPERFRETE_TIMEOUT', 20),
        'webhook_secret' => env('SUPERFRETE_WEBHOOK_SECRET'),
    ],

    'melhorenvio' => [
        'base_url' => env('MELHORENVIO_BASE_URL', 'https://sandbox.melhorenvio.com.br'),
        'token' => env('MELHORENVIO_TOKEN'),
        'user_agent' => env('MELHORENVIO_USER_AGENT', 'Guinnu Atacadao (allanranier18@gmail.com)'),
        'timeout' => (int) env('MELHORENVIO_TIMEOUT', 20),
        'webhook_secret' => env('MELHORENVIO_WEBHOOK_SECRET'),
    ],

    // Mercado Pago (gateway de pagamento). O host da API é o mesmo em sandbox e
    // produção — o ambiente é definido pelo par de credenciais (teste x produção).
    'mercadopago' => [
        'base_url' => env('MERCADOPAGO_BASE_URL', 'https://api.mercadopago.com'),
        'environment' => env('MERCADOPAGO_ENVIRONMENT', 'sandbox'),
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        'timeout' => (int) env('MERCADOPAGO_TIMEOUT', 20),
    ],

];
