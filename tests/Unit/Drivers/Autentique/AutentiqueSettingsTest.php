<?php

declare(strict_types=1);

use ElePHPant\ESignature\Drivers\Autentique\AutentiqueSettings;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;

/**
 * @param  array<string, mixed>  $config
 */
function settings(array $config): AutentiqueSettings
{
    return new AutentiqueSettings('autentique', $config);
}

test('the numbers have their defaults', function (): void {
    expect(settings([])->maxDownloadBytes())->toBe(20 * 1024 * 1024)
        ->and(settings(['max_download_bytes' => ''])->maxDownloadBytes())->toBe(20 * 1024 * 1024)
        ->and(settings([])->maxFileBytes())->toBe(5 * 1024 * 1024)
        ->and(settings([])->reconcileSkew())->toBe(300)
        ->and(settings([])->timeout())->toBe(60.0)
        ->and(settings([])->connectTimeout())->toBe(10.0);
});

test('a dump does not show the token or the webhook secrets', function (): void {
    $settings = settings(['token' => 'secret-token', 'webhook' => ['secrets' => ['secret-hmac']]]);

    assertHidden(dumped($settings), ['secret-token', 'secret-hmac']);
    expect($settings->webhookSecrets())->toBe(['secret-hmac']);
});

test('a setting that is not valid is named without its value', function (): void {
    expect(fn (): int => settings(['max_download_bytes' => 'secret-value'])->maxDownloadBytes())
        ->toThrow(InvalidConfiguration::class, '"max_download_bytes"');
});
