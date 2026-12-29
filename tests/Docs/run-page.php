<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

use function Orchestra\Testbench\container;

/*
 * Runs one script of documentation examples in a new Laravel application of the Testbench, where the HTTP client of
 * Laravel refuses any request that was not faked. One process per page, because pages in two languages declare the
 * same names.
 */

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = container(options: ['load_environment_variables' => false])->createApplication();
$application->make(Kernel::class)->bootstrap();

Http::preventStrayRequests();

$arguments = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$script = $arguments[1] ?? null;

if (! is_string($script) || ! is_file($script)) {
    fwrite(STDERR, "usage: run-page.php <script>\n");

    exit(64);
}

// The handler Laravel installs would print an uncaught error and end with success.
try {
    (static function (string $script): void {
        require $script;
    })($script);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");

    exit(1);
}
