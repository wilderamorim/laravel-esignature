<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Docs;

use RuntimeException;
use Symfony\Component\Process\Process;

final class PageRunner
{
    public static function run(string $script): string
    {
        $process = new Process([PHP_BINARY, __DIR__.'/run-page.php', $script]);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('The example failed: '.$process->getOutput().$process->getErrorOutput());
        }

        return $process->getOutput();
    }
}
