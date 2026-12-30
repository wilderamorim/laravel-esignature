<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Contract;

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Testing\DriverContractTestCase;
use ElePHPant\ESignature\Testing\Scenario;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Payloads;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * The Autentique driver held to the suite. What needs find(), resume() or download() waits for Story 2.2.
 */
final class AutentiqueDriverContractTest extends DriverContractTestCase
{
    private const NOT_YET = 'The driver has no find(), resume() or download() until version 0.1 gets them.';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('esignature.connections.autentique.token', 'contract-secret-token');
        config()->set('esignature.connections.autentique.sandbox', true);
    }

    public function test_resume_of_a_submission_without_answer_adopts_and_creates_nothing(): void
    {
        $this->markTestSkipped(self::NOT_YET);
    }

    public function test_resume_of_a_refused_submission_creates_nothing(): void
    {
        $this->markTestSkipped(self::NOT_YET);
    }

    public function test_resume_refuses_a_request_that_is_not_the_one_submitted(): void
    {
        $this->markTestSkipped(self::NOT_YET);
    }

    public function test_resume_confirms_a_known_remote_id_without_submitting_again(): void
    {
        $this->markTestSkipped(self::NOT_YET);
    }

    public function test_a_missing_request_is_not_found(): void
    {
        $this->markTestSkipped(self::NOT_YET);
    }

    public function test_resume_of_a_missing_request_creates_nothing(): void
    {
        $this->markTestSkipped(self::NOT_YET);
    }

    public function test_a_signed_file_that_does_not_exist_yet_is_not_available(): void
    {
        $this->markTestSkipped(self::NOT_YET);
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

    // The scenarios about reads get the creation answer too: the reads themselves come with Story 2.2.
    protected function arrange(Scenario $scenario): void
    {
        MockClient::global([CreateDocument::class => match ($scenario) {
            Scenario::SubmitRejected => MockResponse::make('', 400),
            Scenario::SubmitRateLimited => MockResponse::make(['message' => 'Too Many Attempts.'], 429),
            Scenario::SubmitOutcomeUnknown => MockResponse::make('', 500),
            Scenario::SubmitSucceeds, Scenario::RequestPending, Scenario::RequestMissing, Scenario::SignedNotAvailable => MockResponse::make(Payloads::created()),
        }]);
    }
}
