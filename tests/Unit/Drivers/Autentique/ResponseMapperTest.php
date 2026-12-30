<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Drivers\Autentique\ResponseMapper;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Payloads;
use ElePHPant\ESignature\Tests\TestCase;
use Illuminate\Support\Facades\Date;

uses(TestCase::class);

beforeEach(fn () => Date::setTestNow('2030-06-01T12:00:00Z'));
afterEach(fn () => Date::setTestNow());

/** @param array<string, mixed> $overrides */
function mapped(array $overrides = []): RemoteRequest
{
    return (new ResponseMapper)->map(Payloads::document($overrides), 'autentique');
}

test('a document becomes a remote request', function (): void {
    $document = Payloads::document(['signed_count' => 1, 'deadline_at' => '2030-07-01T00:00:00.000000Z']);
    $remote = (new ResponseMapper)->map($document, 'autentique');

    expect($remote->reference->connection)->toBe('autentique')
        ->and($remote->reference->id)->toBe('document-1')
        ->and($remote->title)->toBe('Service agreement 2030-017')
        ->and($remote->status)->toBe(Status::Pending)
        ->and($remote->providerStatus)->toBeNull()
        ->and($remote->signerCount)->toBe(2)
        ->and($remote->signedCount)->toBe(1)
        ->and($remote->declinedCount)->toBe(0)
        ->and($remote->createdAt?->format(DATE_ATOM))->toBe('2030-01-02T03:04:05+00:00')
        ->and($remote->expiresAt?->format(DATE_ATOM))->toBe('2030-07-01T00:00:00+00:00')
        ->and($remote->raw)->toBe($document);
});

test('a signature without an action is left out', function (): void {
    $remote = mapped();

    expect(array_column($remote->signers, 'id'))->toBe(['signer-1', 'signer-2']);
});

test('a signer takes its name and email from the signature, and else from the user', function (): void {
    [$ann, $bob] = mapped()->signers;
    [$own] = mapped(['signatures' => [Payloads::signature([
        'name' => 'Own Name', 'email' => 'own@example.com', 'user' => ['name' => 'User Name', 'email' => 'user@example.com'],
    ])]])->signers;

    expect([$ann->name, $ann->email, $ann->signingUrl])->toBe(['Ann Doe', 'ann@example.com', null])
        ->and([$bob->name, $bob->email, $bob->signingUrl])->toBe(['Bob Roe', null, 'https://example.test/sign/bob'])
        ->and([$own->name, $own->email])->toBe(['Own Name', 'own@example.com']);
});

test('the status of a signer follows what happened', function (array $events, SignerStatus $status): void {
    /** @var array<string, mixed> $events */
    [$signer] = mapped(['signatures' => [Payloads::signature($events)]])->signers;

    expect($signer->status)->toBe($status);
})->with([
    [[], SignerStatus::Pending],
    [['viewed' => ['created_at' => '2030-01-03T00:00:00Z']], SignerStatus::Viewed],
    [['viewed' => ['created_at' => '2030-01-03T00:00:00Z'], 'signed' => ['created_at' => '2030-01-04T00:00:00Z']], SignerStatus::Signed],
    [['signed' => ['created_at' => '2030-01-04T00:00:00Z'], 'rejected' => ['created_at' => '2030-01-05T00:00:00Z']], SignerStatus::Declined],
]);

test('the dates and the reason of a signer are read', function (): void {
    [$signer] = mapped(['signatures' => [Payloads::signature([
        'viewed' => ['created_at' => '2030-01-03T00:00:00.000000Z'],
        'signed' => ['created_at' => '2030-01-04T00:00:00.000000Z'],
        'rejected' => ['created_at' => '2030-01-05T00:00:00.000000Z', 'reason' => 'Wrong amount.'],
    ])]])->signers;

    expect($signer->viewedAt?->format('m-d'))->toBe('01-03')
        ->and($signer->signedAt?->format('m-d'))->toBe('01-04')
        ->and($signer->declinedAt?->format('m-d'))->toBe('01-05')
        ->and($signer->declineReason)->toBe('Wrong amount.');
});

test('a role is read without regard to case or underscore', function (?string $action, ?Role $role): void {
    [$signer] = mapped(['signatures' => [Payloads::signature(['action' => ['name' => $action]])]])->signers;

    expect($signer->role)->toBe($role);
})->with([
    ['SIGN', Role::Sign],
    ['Sign', Role::Sign],
    ['APPROVE', Role::Approve],
    ['RECOGNIZE', Role::Recognize],
    ['SIGN_AS_A_WITNESS', Role::Witness],
    ['SignAsAWitness', Role::Witness],
    ['ACKNOWLEDGE_RECEIPT', Role::AcknowledgeReceipt],
    ['ENDORSE_IN_BLACK', null],
    [null, null],
]);

test('the status of the request is the first rule that applies', function (array $document, Status $status): void {
    /** @var array<string, mixed> $document */
    expect(mapped($document)->status)->toBe($status);
})->with([
    'no signature counter' => [['signatures_count' => null], Status::Unknown],
    'no signed counter' => [['signed_count' => null], Status::Unknown],
    'no rejected counter' => [['rejected_count' => null], Status::Unknown],
    'no signer' => [['signatures_count' => 0], Status::Unknown],
    'deleted, even if signed' => [['deleted_at' => '2030-01-03T00:00:00Z', 'signed_count' => 2], Status::Unknown],
    'everyone signed' => [['signed_count' => 2], Status::Completed],
    'everyone signed after the deadline' => [['signed_count' => 2, 'deadline_at' => '2030-01-03T00:00:00Z'], Status::Completed],
    'refused, which stops' => [['rejected_count' => 1], Status::Declined],
    'refused, others may still sign' => [['rejected_count' => 1, 'stop_on_rejected' => false], Status::Pending],
    'refused, nobody left' => [['rejected_count' => 1, 'signed_count' => 1, 'stop_on_rejected' => false], Status::Declined],
    'refused, everyone' => [['rejected_count' => 2, 'stop_on_rejected' => false], Status::Declined],
    'refused before the deadline passed' => [['rejected_count' => 1, 'deadline_at' => '2030-01-03T00:00:00Z'], Status::Declined],
    'deadline passed' => [['deadline_at' => '2030-06-01T11:59:59Z'], Status::Expired],
    'deadline now' => [['deadline_at' => '2030-06-01T12:00:00Z'], Status::Expired],
    'deadline ahead' => [['deadline_at' => '2030-06-01T12:00:01Z'], Status::Pending],
    'partly signed' => [['signed_count' => 1], Status::Pending],
]);

test('values of an unexpected type are ignored, never a failure', function (): void {
    $remote = (new ResponseMapper)->map([
        'id' => 'document-1',
        'name' => ['x'],
        'created_at' => 'tomorrow',
        'deadline_at' => '2030-99-99T00:00:00Z',
        'signatures_count' => '2',
        'signatures' => ['text', ['action' => 'SIGN', 'public_id' => 7, 'user' => 'x', 'link' => 'y', 'signed' => 'yes']],
    ], 'autentique');

    expect($remote->title)->toBeNull()
        ->and($remote->createdAt)->toBeNull()
        ->and($remote->expiresAt)->toBeNull()
        ->and($remote->signerCount)->toBe(0)
        ->and($remote->signedCount)->toBe(0)
        ->and($remote->declinedCount)->toBe(0)
        ->and($remote->status)->toBe(Status::Unknown)
        ->and($remote->signers)->toHaveCount(1)
        ->and($remote->signers[0]->id)->toBe('')
        ->and($remote->signers[0]->role)->toBeNull()
        ->and($remote->signers[0]->status)->toBe(SignerStatus::Signed)
        ->and($remote->signers[0]->signedAt)->toBeNull();

    expect((new ResponseMapper)->map(['id' => null, 'signatures' => 'x'], 'autentique')->signers)->toBe([])
        ->and((new ResponseMapper)->map([], 'autentique')->reference->id)->toBe('')
        ->and(mapped(['created_at' => 'around 2030-01-01'])->createdAt)->toBeNull()
        ->and(mapped(['created_at' => '2030-01-02 03:04:05'])->createdAt?->getTimezone()->getName())->toBe('UTC')
        ->and(mapped(['name' => ''])->title)->toBeNull();
});

test('a dump shows no personal data or link of a mapped document', function (): void {
    assertHidden(dumped(mapped()), ['ann@example.com', 'Bob Roe', 'https://example.test/sign/bob']);
});

test('the counter of refusals is reported', function (): void {
    expect(mapped(['rejected_count' => 1])->declinedCount)->toBe(1);
});
