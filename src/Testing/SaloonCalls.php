<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use Saloon\Config;

/**
 * Counts the requests made with Saloon in this process and refuses the ones without a mock.
 *
 * @internal
 */
final class SaloonCalls
{
    private static bool $watched = false;

    private static int $count = 0;

    public static function watch(): void
    {
        // Each call adds a global middleware to Saloon, so only once.
        if (self::$watched) {
            return;
        }

        Config::preventStrayRequests();
        Config::globalMiddleware()->onRequest(static function (): void {
            self::$count++;
        });
        self::$watched = true;
    }

    public static function count(): int
    {
        return self::$count;
    }
}
