<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Contract;

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Testing\DriverContractTestCase;
use ElePHPant\ESignature\Testing\Scenario;
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeApi;
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeDriver;

final class AcmeDriverContractTest extends DriverContractTestCase
{
    private AcmeApi $api;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api = new AcmeApi;
    }

    protected function driver(): Driver
    {
        return new AcmeDriver('acme', $this->api);
    }

    // This driver does not use Saloon, so the suite has to be told when the provider was called.
    protected function providerCalls(): int
    {
        return $this->api->calls;
    }

    protected function request(): SignatureRequest
    {
        return SignatureRequest::make('Service agreement 2030-017')
            ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
            ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));
    }

    // With a driver that uses Saloon, this is where MockClient::global() gets the responses.
    protected function arrange(Scenario $scenario): void
    {
        $this->api->failure = match ($scenario) {
            Scenario::SubmitRejected => 'refused',
            Scenario::SubmitRateLimited => 'limited',
            Scenario::SubmitOutcomeUnknown => 'timeout',
            Scenario::SubmitSucceeds, Scenario::RequestPending, Scenario::RequestMissing, Scenario::SignedNotAvailable => null,
        };
    }
}
