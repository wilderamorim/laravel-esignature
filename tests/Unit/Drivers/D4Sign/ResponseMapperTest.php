<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Drivers\D4Sign\ResponseMapper;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Tests\Fixtures\D4Sign\Payloads;

/** @param array<string, mixed> $with */
function d4mapped(array $with = []): RemoteRequest
{
    return (new ResponseMapper)->map(Payloads::document($with), 'd4sign');
}

test('a document is mapped', function (): void {
    $document = Payloads::document(['list' => [
        Payloads::signer(),
        Payloads::signer([
            'key_signer' => 'signer-key-2',
            'user_name' => 'Bob Roe',
            'email' => 'bob@example.com',
            'signed' => '1',
            'type' => '5',
            'sign_info' => ['date_signed_atom' => '2030-01-02T03:04:05-03:00', 'ip' => '203.0.113.7'],
        ]),
    ]]);

    $remote = (new ResponseMapper)->map($document, 'd4sign');
    [$ann, $bob] = $remote->signers;

    expect($remote->reference)->toEqual(new RequestReference('d4sign', '00000000-0000-4000-8000-000000000001'))
        ->and($remote->title)->toBe('Service agreement 2030-017')
        ->and($remote->status)->toBe(Status::Pending)
        ->and($remote->providerStatus)->toBe('3')
        ->and([$remote->signerCount, $remote->signedCount, $remote->declinedCount])->toBe([2, 1, 0])
        ->and($remote->createdAt)->toBeNull()
        ->and($remote->expiresAt)->toBeNull()
        ->and($remote->raw)->toBe($document)
        ->and([$ann->id, $ann->name, $ann->email, $ann->role, $ann->status, $ann->signedAt, $ann->signingUrl])
        ->toBe(['signer-key-1', null, 'ann@example.com', Role::Sign, SignerStatus::Pending, null, null])
        ->and([$bob->id, $bob->name, $bob->email, $bob->role, $bob->status, $bob->signingUrl])
        ->toBe(['signer-key-2', 'Bob Roe', 'bob@example.com', Role::Witness, SignerStatus::Signed, null])
        ->and($bob->signedAt?->format(DATE_ATOM))->toBe('2030-01-02T03:04:05-03:00');
    assertHidden(dumped($remote).serialize($remote), ['203.0.113.7']);
});

test('the status of a number is kept as text, and a missing one is null', function (): void {
    expect(d4mapped(['statusId' => 6])->providerStatus)->toBe('6')
        ->and(d4mapped(['statusId' => 6])->status)->toBe(Status::Canceled)
        ->and(d4mapped(['statusId' => null])->providerStatus)->toBeNull()
        ->and(d4mapped(['statusId' => ['3']])->providerStatus)->toBeNull();
});

test('the title loses only the final " pdf"', function (mixed $name, ?string $title): void {
    expect(d4mapped(['nameDoc' => $name])->title)->toBe($title);
})->with([
    ['Contract v2 pdf', 'Contract v2'],
    ['A pdf pdf', 'A pdf'],
    ['pdf of it', 'pdf of it'],
    ['Contract.pdf', 'Contract.pdf'],
    [' pdf', null],
    ['', null],
    [null, null],
    [12, null],
]);

test('a document without signers has none', function (mixed $list): void {
    $remote = d4mapped(['list' => $list]);

    expect($remote->signers)->toBe([])
        ->and([$remote->signerCount, $remote->signedCount])->toBe([0, 0]);
})->with([[null], ['text'], [['text', 1]]]);

test('a row that is not one does not break the list', function (): void {
    $remote = d4mapped(['list' => ['text', Payloads::signer(['signed' => 1])]]);

    expect($remote->signerCount)->toBe(1)
        ->and($remote->signedCount)->toBe(1)
        ->and(array_keys($remote->signers))->toBe([0]);
});

test('type gives the role', function (mixed $type, ?Role $role): void {
    expect(d4mapped(['list' => [Payloads::signer(['type' => $type])]])->signers[0]->role)->toBe($role);
})->with([
    ['1', Role::Sign],
    [2, Role::Approve],
    ['3', Role::Recognize],
    ['5', Role::Witness],
    ['7', Role::AcknowledgeReceipt],
    ['4', null],
    [null, null],
    [['1'], null],
]);

test('a value of an unexpected type never raises', function (): void {
    $signer = d4mapped(['list' => [[
        'key_signer' => 1, 'user_name' => [], 'email' => false, 'signed' => true, 'sign_info' => 'x',
    ]]])->signers[0];

    expect([$signer->id, $signer->name, $signer->email, $signer->status, $signer->signedAt])
        ->toBe(['', null, null, SignerStatus::Pending, null])
        ->and(d4mapped(['uuidDoc' => 5])->reference->id)->toBe('');
});

test('a date that is not ATOM is no date', function (mixed $date): void {
    $row = Payloads::signer(['sign_info' => ['date_signed_atom' => $date]]);

    expect(d4mapped(['list' => [$row]])->signers[0]->signedAt)->toBeNull();
})->with([['tomorrow'], ['2030-02-30T12:00:00+00:00'], ['2030-01-02 03:04:05'], ["2030-01-02T03:04:05-03:00\0"], [''], [20300102]]);
