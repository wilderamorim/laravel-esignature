<?php

declare(strict_types=1);

return [

    // The connection used by validate() and submit().
    'default' => env('ESIGNATURE_CONNECTION', 'autentique'),

    'connections' => [

        'autentique' => [
            'driver' => 'autentique',
            'token' => env('AUTENTIQUE_TOKEN'),

            // Required, with no default: without the sandbox, a document is real and may be billed.
            'sandbox' => env('AUTENTIQUE_SANDBOX'),

            'endpoint' => 'https://api.autentique.com.br/v2/graphql',

            // Seconds.
            'timeout' => 60,
            'connect_timeout' => 10,

            // The limit of the free plan. Paid plans accept 20 MB.
            'max_file_bytes' => 5 * 1024 * 1024,

            // Seconds of clock difference tolerated by resume().
            'reconcile_skew' => 300,

            'webhook' => [
                // One per endpoint type.
                'secrets' => [
                    env('AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT'),
                    env('AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE'),
                ],
            ],
        ],

    ],

    // The route of the package for webhooks.
    'webhooks' => [
        'enabled' => false,
        'path' => 'esignature/webhooks',
        'middleware' => [],
    ],

];
