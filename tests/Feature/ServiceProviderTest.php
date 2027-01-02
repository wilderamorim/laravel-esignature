<?php

declare(strict_types=1);

use ElePHPant\ESignature\ESignatureManager;
use ElePHPant\ESignature\ESignatureServiceProvider;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

test('the manager is one for the application, and the facade points to it', function (): void {
    expect(app(ESignatureManager::class))->toBe(app(ESignatureManager::class))
        ->toBe(ESignature::getFacadeRoot());
});

test('Laravel discovers the provider and the facade', function (): void {
    $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect(data_get($composer, 'extra.laravel'))->toBe([
        'providers' => [ESignatureServiceProvider::class],
        'aliases' => ['ESignature' => ESignature::class],
    ]);
});

test('the configuration has the connection and webhook defaults', function (): void {
    expect(config('esignature'))->toBe([
        'default' => 'autentique',
        'connections' => [
            'autentique' => [
                'driver' => 'autentique',
                'token' => null,
                'sandbox' => null,
                'endpoint' => 'https://api.autentique.com.br/v2/graphql',
                'timeout' => 60,
                'connect_timeout' => 10,
                'max_file_bytes' => 5 * 1024 * 1024,
                'max_download_bytes' => 20 * 1024 * 1024,
                'reconcile_skew' => 300,
                'webhook' => ['secrets' => [null, null]],
            ],
            'd4sign' => [
                'driver' => 'd4sign',
                'token_api' => null,
                'crypt_key' => null,
                'sandbox' => null,
                'safe' => null,
                'timeout' => 60,
                'connect_timeout' => 10,
                'folder' => null,
                'timezone' => 'America/Sao_Paulo',
                'max_file_bytes' => 20 * 1024 * 1024,
                'max_download_bytes' => 20 * 1024 * 1024,
                'webhook' => [
                    'url' => null,
                    'secret' => null,
                    'mac_secret' => null,
                    'require_hmac' => false,
                    'allow_unverified' => false,
                ],
            ],
        ],
        'webhooks' => ['enabled' => false, 'path' => 'esignature/webhooks', 'middleware' => []],
    ]);
});

test('the configuration is published under its own tag', function (): void {
    $published = config_path('esignature.php');
    File::delete($published);

    try {
        expect(Artisan::call('vendor:publish', ['--tag' => 'esignature-config']))->toBe(0);

        expect(File::get($published))->toBe(File::get(__DIR__.'/../../config/esignature.php'));
    } finally {
        File::delete($published);
    }
});

test('the provider registers without symfony/var-dumper', function (): void {
    // Plain PHP, because a Laravel application would have loaded var-dumper already.
    $process = new Process([PHP_BINARY, __DIR__.'/../Fixtures/register-without-var-dumper.php']);
    $process->mustRun();

    expect($process->getOutput())->toBe('registered without var-dumper');
});
