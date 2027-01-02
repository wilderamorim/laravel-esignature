<?php

declare(strict_types=1);

use ElePHPant\ESignature\Transport\ResponseReader;
use Psr\Http\Message\StreamInterface;
use Saloon\Enums\Method;
use Saloon\Exceptions\NoMockResponseFoundException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\SoloRequest;

function fileRequest(): SoloRequest
{
    return new class extends SoloRequest
    {
        protected Method $method = Method::GET;

        public function resolveEndpoint(): string
        {
            return 'https://files.example.test/contract.pdf';
        }
    };
}

test('a download gives the file and closes its buffer', function (): void {
    $sink = null;
    MockClient::global([function (PendingRequest $pending) use (&$sink): MockResponse {
        $sink = $pending->config()->get('sink');

        return MockResponse::make('%PDF-1.7', 200);
    }]);

    [$status, $contents] = (new ResponseReader('Acme', 'acme'))->download(fileRequest(), 100);

    assert($sink instanceof StreamInterface);
    expect($status)->toBe(200)
        ->and($contents)->toBe('%PDF-1.7')
        ->and($sink->isReadable())->toBeFalse();
});

test('a request without a mock is not reported as a provider that did not answer', function (): void {
    MockClient::global([]);

    (new ResponseReader('Acme', 'acme'))->download(fileRequest(), 100);
})->throws(NoMockResponseFoundException::class);
