<?php

declare(strict_types=1);

use Saloon\Config;
use Saloon\Http\Faking\MockClient;

// Once for the whole run: each call adds another global middleware.
Config::preventStrayRequests();

pest()->afterEach(function (): void {
    MockClient::destroyGlobal();
})->in(__DIR__);
