<?php

declare(strict_types=1);

use ElePHPant\ESignature\Http\WebhookController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

// Outside the "web" group: a provider has no session and no CSRF token. The optional segment is for a driver whose
// provider is told a secret in the address; the driver reads it from the request.
Route::post(rtrim(Config::string('esignature.webhooks.path'), '/').'/{connection}/{secret?}', WebhookController::class)
    ->middleware((array) Config::get('esignature.webhooks.middleware'))
    ->name('esignature.webhook');
