<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Contract;

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Testing\DriverContractTestCase;
use ElePHPant\ESignature\Testing\ESignatureFake;
use ElePHPant\ESignature\Testing\Scenario;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;
use Illuminate\Contracts\Foundation\Application;
use Saloon\Enums\Method;
use Saloon\Http\Connector;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

/**
 * The fake, held to the same suite as a driver. Its validation is the one of the configured driver, here a stand-in
 * that refuses a request without a document.
 */
final class FakeDriverContractTest extends DriverContractTestCase
{
    private ESignatureFake $fake;

    protected function setUp(): void
    {
        parent::setUp();

        // A dot in the name, which must not be read as a level of the configuration.
        config()->set('esignature.connections', ['contract.tenant' => [
            'driver' => 'strict',
            'strict' => true,
            'token' => 'contract-secret-token',
        ]]);
        ESignature::extend('strict', static function (Application $app, array $config, string $name): Driver {
            /** @var array<string, mixed> $config */
            return new FixtureDriver($name, $config);
        });
        $this->fake = ESignature::fake();
    }

    public function test_the_suite_looks_for_the_token_of_the_connection(): void
    {
        $this->assertSame('contract-secret-token', $this->token());
    }

    public function test_the_suite_counts_the_requests_of_saloon(): void
    {
        MockClient::global(['*' => MockResponse::make()]);
        $calls = $this->providerCalls();
        $connector = new class extends Connector
        {
            public function resolveBaseUrl(): string
            {
                return 'https://api.example.com';
            }
        };

        $connector->send(new class extends Request
        {
            protected Method $method = Method::GET;

            public function resolveEndpoint(): string
            {
                return '/';
            }
        });

        $this->assertSame($calls + 1, $this->providerCalls());
    }

    protected function driver(): Driver
    {
        return $this->fake->connection('contract.tenant');
    }

    protected function request(): SignatureRequest
    {
        return SignatureRequest::make('Service agreement 2030-017')
            ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
            ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com', phone: '+5511900000000', cpf: '00000000000'))
            ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link));
    }

    protected function arrange(Scenario $scenario): void
    {
        match ($scenario) {
            Scenario::SubmitRejected => $this->fake->throwOnNextSubmit(new ProviderRejected('Refused.')),
            Scenario::SubmitRateLimited => $this->fake->throwOnNextSubmit(new RateLimited('Too many requests.')),
            Scenario::SubmitOutcomeUnknown => $this->fake->unknownOutcomeOnNextSubmit(),
            // What a new fake already does.
            Scenario::SubmitSucceeds, Scenario::RequestPending, Scenario::RequestMissing, Scenario::SignedNotAvailable => null,
        };
    }
}
