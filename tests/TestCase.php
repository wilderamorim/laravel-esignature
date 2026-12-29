<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests;

use ElePHPant\ESignature\ESignatureServiceProvider;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [ESignatureServiceProvider::class];
    }
}
