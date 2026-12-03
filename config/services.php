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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Pasarela de pagos Wompi (pagos de inscripción a eventos).
    | Las llaves se obtienen en el panel de comercio de Wompi
    | (Desarrolladores → Llaves). Con llaves «pub_test_…» se usa el entorno de
    | pruebas (tarjetas de prueba, sin dinero real). Mientras estén vacías, el
    | botón «Pagar» usa el enlace manual que puso el coordinador.
    */
    'wompi' => [
        'public_key' => env('WOMPI_PUBLIC_KEY'),
        'integrity_secret' => env('WOMPI_INTEGRITY_SECRET'),
        'events_secret' => env('WOMPI_EVENTS_SECRET'),
        'checkout_url' => env('WOMPI_CHECKOUT_URL', 'https://checkout.wompi.co/p/'),
    ],

    // Pasarela de PRUEBAS integrada (App\Services\Pagos\PasarelaDePruebas):
    // permite demostrar el flujo de pago completo sin cuenta de Wompi.
    // Si Wompi está configurado, se usa Wompi.
    'pagos' => [
        'demo' => (bool) env('PAGOS_DEMO', false),
    ],

];
