<?php

declare(strict_types=1);

use ElePHPant\ESignature\Drivers\D4Sign\D4SignSettings;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;

test('neither key nor secret shows in a dump of the settings', function (): void {
    $settings = new D4SignSettings('d4sign', ['token_api' => 'synthetic-token', 'webhook' => ['secret' => 'synthetic-secret']]);

    expect($settings->__debugInfo())->toBe(['connection' => 'd4sign', 'config' => '********']);
    assertHidden(dumped($settings), ['synthetic-token', 'synthetic-secret']);
});

test('sandbox, safe and webhook url are read from the connection', function (): void {
    $settings = new D4SignSettings('d4sign', ['sandbox' => '0', 'safe' => 'abc-1', 'webhook' => ['url' => 'https://example.test/h']]);

    expect($settings->sandbox())->toBeFalse()
        ->and($settings->safe())->toBe('abc-1')
        ->and($settings->webhookUrl())->toBe('https://example.test/h')
        ->and((new D4SignSettings('d4sign', []))->webhookUrl())->toBeNull();
});

test('the timeouts have their defaults, and the connector shows no key', function (): void {
    $connector = (new D4SignSettings('d4sign', ['token_api' => 'synthetic-token', 'sandbox' => true, 'safe' => 'abc']))->connector();

    expect([$connector->config()->get('timeout'), $connector->config()->get('connect_timeout')])->toBe([60.0, 10.0])
        ->and($connector->__debugInfo())->toBe([
            'endpoint' => 'https://sandbox.d4sign.com.br/api/v1',
            'tokenAPI' => '********',
            'cryptKey' => '********',
        ]);
});

test('a safe with a line break at the end is refused', function (): void {
    (new D4SignSettings('d4sign', ['safe' => "abc\n"]))->safe();
})->throws(InvalidConfiguration::class);
