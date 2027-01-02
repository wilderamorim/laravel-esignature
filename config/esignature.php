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

            // The signed PDF can be larger than the upload.
            'max_download_bytes' => env('AUTENTIQUE_MAX_DOWNLOAD_BYTES', 20 * 1024 * 1024),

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

        'd4sign' => [
            'driver' => 'd4sign',

            // Both go in the query string of every request: see the security page. D4Sign documents the crypt key as
            // optional, and the package was only tested with it empty or set in the sandbox.
            'token_api' => env('D4SIGN_TOKEN_API'),
            'crypt_key' => env('D4SIGN_CRYPT_KEY'),

            // Required, with no default: true uses the sandbox, false production.
            'sandbox' => env('D4SIGN_SANDBOX'),

            // Required: the id of the safe that receives the documents, made in the D4Sign panel.
            'safe' => env('D4SIGN_SAFE'),

            // Seconds.
            'timeout' => 60,
            'connect_timeout' => 10,

            // A folder of the safe. D4Sign documents it, and it was not tested.
            'folder' => null,

            // The one of the date of the deadline.
            'timezone' => 'America/Sao_Paulo',
            'max_file_bytes' => 20 * 1024 * 1024,

            // No effect yet: download is not implemented.
            'max_download_bytes' => 20 * 1024 * 1024,

            'webhook' => [
                // A public https address, without a query string or a fragment. It is registered on each document, with
                // the secret as its last segment. Receiving is not implemented yet.
                'url' => null,
                'secret' => env('D4SIGN_WEBHOOK_SECRET'),
                'mac_secret' => env('D4SIGN_MAC_SECRET'),
                'require_hmac' => false,
                'allow_unverified' => false,
            ],
        ],

        // Register your custom driver with ESignature::extend('acme', ...) in a service provider's boot() method.
        // 'acme' => [
        //     'driver' => 'acme',
        // ],

    ],

    // The route of the package for webhooks.
    'webhooks' => [
        'enabled' => false,
        'path' => 'esignature/webhooks',
        'middleware' => [],
    ],

];
