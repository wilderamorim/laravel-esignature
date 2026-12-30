<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\Reconciler;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;

/** Sent by submission() at 2030-01-02 03:04:05.123456 -03:00, which is 06:04:05 UTC. */
function contractRequest(Signer ...$signers): SignatureRequest
{
    return new SignatureRequest(
        'Contract',
        [Document::fromContents('%PDF-', 'contract.pdf')],
        array_values($signers === [] ? [
            new Signer(name: 'Ann Doe', email: 'ann@example.com'),
            new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link),
        ] : $signers),
    );
}

function byEmail(string $email, ?string $name = null): SignerState
{
    return new SignerState('s', $name, $email, null, SignerStatus::Pending);
}

function byLink(?string $name, ?string $email = null): SignerState
{
    return new SignerState('s', $name, $email, null, SignerStatus::Pending, 'https://example.test/sign');
}

/** @param ?list<SignerState> $signers */
function listedAs(
    ?array $signers = null,
    string $id = 'document-1',
    ?string $title = 'Contract',
    ?string $createdAt = '2030-01-02T06:04:06Z',
): RemoteRequest {
    $signers ??= [byEmail('ann@example.com'), byLink('Bob Roe')];

    return new RemoteRequest(
        new RequestReference('autentique', $id),
        $title,
        Status::Pending,
        null,
        count($signers),
        0,
        0,
        $signers,
        $createdAt === null ? null : new DateTimeImmutable($createdAt),
        null,
    );
}

/**
 * @param  list<RemoteRequest>  $documents
 * @return list<string>
 */
function candidatesOf(array $documents, ?SignatureRequest $request = null, ?Submission $submission = null): array
{
    $found = (new Reconciler)->candidates($documents, $submission ?? submission(), $request ?? contractRequest(), 300);

    return array_column($found, 'id');
}

test('no document, one or several may be the one', function (): void {
    expect(candidatesOf([]))->toBe([])
        ->and(candidatesOf([listedAs()]))->toBe(['document-1'])
        ->and(candidatesOf([listedAs(), listedAs(title: 'Contract 2'), listedAs(id: 'document-2')]))->toBe(['document-1', 'document-2']);
});

test('only the whole title matches', function (?string $title): void {
    expect(candidatesOf([listedAs(title: $title)]))->toBe([]);
})->with(['Contract 2', 'My Contract', 'contract', 'Contract ', null]);

test('a document made before the submission, beyond the clock difference, is not it', function (?string $createdAt, bool $matches): void {
    expect(candidatesOf([listedAs(createdAt: $createdAt)]) !== [])->toBe($matches);
})->with([
    ['2030-01-02T06:04:05Z', true],
    ['2030-01-02T05:59:05Z', true],
    ['2030-01-02T05:59:04Z', false],
    ['2030-01-03T00:00:00Z', true],
    [null, false],
]);

test('a document without an id is not a candidate', function (): void {
    expect(candidatesOf([listedAs(id: '')]))->toBe([]);
});

test('the signers have to be the same ones', function (array $signers, bool $matches): void {
    /** @var list<SignerState> $signers */
    expect(candidatesOf([listedAs($signers)]) !== [])->toBe($matches);
})->with([
    'another order' => [[byLink('Bob Roe'), byEmail('ann@example.com')], true],
    'another case of the email' => [[byEmail('ANN@Example.com'), byLink('Bob Roe')], true],
    'the provider knows another name of an email signer' => [[byEmail('ann@example.com', 'Ann D.'), byLink('Bob Roe')], true],
    'a link signer with a known email' => [[byEmail('ann@example.com'), byLink('Bob Roe', 'bob@example.com')], true],
    'a link signer whose link is no longer given' => [[byEmail('ann@example.com'), new SignerState('s', 'Bob Roe', null, null, SignerStatus::Signed)], true],
    'one less' => [[byEmail('ann@example.com')], false],
    'one more' => [[byEmail('ann@example.com'), byLink('Bob Roe'), byLink('Carl')], false],
    'another email' => [[byEmail('other@example.com'), byLink('Bob Roe')], false],
    'another name by link' => [[byEmail('ann@example.com'), byLink('Robert Roe')], false],
    'a link where an email was sent' => [[byLink('Ann Doe'), byLink('Bob Roe')], false],
    'none' => [[], false],
]);

test('a signer with a name and an explicit link channel is compared by name', function (): void {
    $request = contractRequest(new Signer(name: ' Bob Roe ', channel: DeliveryChannel::Link));

    expect(candidatesOf([listedAs([byLink('Bob Roe')])], $request))->toBe(['document-1'])
        ->and(candidatesOf([listedAs([byLink('Ann Doe')])], $request))->toBe([]);
});

test('a signer with a name and no email or channel signs by link', function (): void {
    $request = contractRequest(new Signer(name: 'Bob Roe'));

    expect(candidatesOf([listedAs([byLink('Bob Roe')])], $request))->toBe(['document-1']);
});

test('an email is compared without the spaces around it', function (): void {
    $request = contractRequest(new Signer(email: ' Ann@example.com '));

    expect(candidatesOf([listedAs([byEmail('ann@example.com')])], $request))->toBe(['document-1']);
});

test('two signers with the same email are counted twice', function (): void {
    $request = contractRequest(new Signer(email: 'ann@example.com'), new Signer(email: 'ann@example.com'));

    expect(candidatesOf([listedAs([byEmail('ann@example.com')])], $request))->toBe([])
        ->and(candidatesOf([listedAs([byEmail('ann@example.com'), byEmail('ann@example.com')])], $request))->toBe(['document-1']);
});

test('a name by link is never taken for an email', function (): void {
    $byEmail = contractRequest(new Signer(email: 'ann@example.com'));
    $byName = contractRequest(new Signer(name: 'ann@example.com'));

    expect(candidatesOf([listedAs([byLink('ann@example.com')])], $byEmail))->toBe([])
        ->and(candidatesOf([listedAs([byEmail('ann@example.com')])], $byName))->toBe([]);
});

test('a blank email is no email', function (): void {
    $request = contractRequest(new Signer(name: 'Bob Roe', email: '  '));

    expect(candidatesOf([listedAs([byLink('Bob Roe')])], $request))->toBe(['document-1']);
});
