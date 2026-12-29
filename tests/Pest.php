<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Tests\TestCase;
use PHPUnit\Framework\Assert;
use Saloon\Config;
use Saloon\Http\Faking\MockClient;

// Once for the whole run: each call adds another global middleware.
Config::preventStrayRequests();

pest()->extend(TestCase::class)->in('Feature');

pest()->afterEach(function (): void {
    MockClient::destroyGlobal();
})->in(__DIR__);

/** What print_r() and var_dump() show of a value, both of which follow __debugInfo(). */
function dumped(mixed $value): string
{
    ob_start();
    var_dump($value);

    return print_r($value, true).ob_get_clean();
}

/**
 * @param  list<string>  $secrets
 */
function assertHidden(string $text, array $secrets): void
{
    foreach ($secrets as $secret) {
        Assert::assertStringNotContainsString($secret, $text);
    }
}

function submission(
    ?string $remoteId = null,
    ?string $lastStep = null,
    bool $completed = false,
    ?RemoteRequest $remote = null,
): Submission {
    return new Submission(
        '01JG00000000000000000000AA',
        'autentique',
        'Contract',
        [hash('sha256', '%PDF-')],
        new DateTimeImmutable('2030-01-02 03:04:05.123456', new DateTimeZone('-03:00')),
        $remoteId,
        $lastStep,
        $completed,
        $remote,
    );
}

function remoteRequest(): RemoteRequest
{
    $signer = new SignerState(
        id: 'signer-1',
        name: 'Ann Doe',
        email: 'ann@example.com',
        role: Role::Sign,
        status: SignerStatus::Declined,
        signingUrl: 'https://example.test/sign/secret',
        declinedAt: new DateTimeImmutable('2030-01-03'),
        declineReason: 'I changed my mind',
    );

    return new RemoteRequest(
        new RequestReference('autentique', 'remote-1'),
        'Contract',
        Status::Declined,
        null,
        1,
        0,
        1,
        [$signer],
        new DateTimeImmutable('2030-01-02'),
        null,
        ['secret' => 'raw-secret'],
    );
}
