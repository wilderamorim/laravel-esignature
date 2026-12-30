<?php

declare(strict_types=1);

use ElePHPant\ESignature\Http\WebhookController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

// Outside the "web" group: a provider has no session and no CSRF token.
Route::post(rtrim(Config::string('esignature.webhooks.path'), '/').'/{connection}', WebhookController::class)
    ->middleware((array) Config::get('esignature.webhooks.middleware'))
    ->name('esignature.webhook');
