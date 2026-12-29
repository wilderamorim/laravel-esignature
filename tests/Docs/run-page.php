<?php

declare(strict_types=1);

use ElePHPant\ESignature\ESignatureServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Saloon\Config;

use function Orchestra\Testbench\container;

/*
 * Runs one script of documentation examples in a new Laravel application of the Testbench, where Saloon refuses any
 * request that was not faked. One process per page, because pages in two languages declare the
 * same names.
 */

// What PHP reports while loading an old dependency must not be taken for what an example printed.
ini_set('display_errors', 'stderr');

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = container(options: ['load_environment_variables' => false])->createApplication();
$application->make(Kernel::class)->bootstrap();
// Registered after those of Laravel, as a discovered package is.
$application->register(ESignatureServiceProvider::class);

Config::preventStrayRequests();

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
