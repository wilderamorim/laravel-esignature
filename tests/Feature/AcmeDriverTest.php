<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeApi;
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeDriver;

// The example driver of the documentation, where the contract suite does not reach.

function acmeRequest(string $title): SignatureRequest
{
    return SignatureRequest::make($title)
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(email: 'ann@example.com'));
}

test('the example driver does not confirm the id of another request', function (): void {
    $driver = new AcmeDriver('acme', new AcmeApi);
    $first = $driver->submit(acmeRequest('A'));
    $second = $driver->submit(acmeRequest('B'));
    assert($second->remoteId !== null);

    $driver->resume($first->withRemoteId($second->remoteId), acmeRequest('A'));
})->throws(InvalidRequest::class, 'another request');

test('a failure of the example provider happens once', function (): void {
    $api = new AcmeApi;
    $api->failure = 'refused';
    $driver = new AcmeDriver('acme', $api);

    expect(fn () => $driver->submit(acmeRequest('A')))->toThrow(ProviderRejected::class)
        ->and($driver->submit(acmeRequest('A'))->completed)->toBeTrue();
});
