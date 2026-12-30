<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Contract;

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\DownloadFile;
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\SearchDocuments;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Testing\DriverContractTestCase;
use ElePHPant\ESignature\Testing\Scenario;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Payloads;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * The Autentique driver held to the suite.
 */
final class AutentiqueDriverContractTest extends DriverContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('esignature.connections.autentique.token', 'contract-secret-token');
        config()->set('esignature.connections.autentique.sandbox', true);
    }

    protected function driver(): Driver
    {
        return ESignature::connection('autentique');
    }

    protected function request(): SignatureRequest
    {
        return SignatureRequest::make('Service agreement 2030-017')
            ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
            ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com', cpf: '00000000000'))
            ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link));
    }

    protected function arrange(Scenario $scenario): void
    {
        $notFound = ['errors' => [['message' => 'document_not_found']], 'data' => ['document' => null]];

        MockClient::global([
            CreateDocument::class => match ($scenario) {
                Scenario::SubmitRejected => MockResponse::make('', 400),
                Scenario::SubmitRateLimited => MockResponse::make(['message' => 'Too Many Attempts.'], 429),
                Scenario::SubmitOutcomeUnknown => MockResponse::make('', 500),
                Scenario::SubmitSucceeds, Scenario::RequestPending, Scenario::RequestMissing, Scenario::SignedNotAvailable => MockResponse::make(Payloads::created()),
            },
            GetDocument::class => MockResponse::make(
                $scenario === Scenario::RequestMissing ? $notFound : Payloads::found(),
            ),
            SearchDocuments::class => MockResponse::make(Payloads::listed()),
            DownloadFile::class => MockResponse::make('', 425),
        ]);
    }
}
