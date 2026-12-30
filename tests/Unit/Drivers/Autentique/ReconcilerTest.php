<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\Reconciler;
use ElePHPant\ESignature\Enums\DeliveryChannel;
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

/** @return array<string, mixed> a signature of a signer invited by email */
function byEmail(?string $email, ?string $name = null): array
{
    return ['name' => $name, 'email' => $email, 'action' => ['name' => 'SIGN'], 'link' => null];
}

/** @return array<string, mixed> a signature of a signer by link */
function byLink(?string $name, ?string $accountEmail = null): array
{
    return [
        'name' => $name,
        'email' => null,
        'action' => ['name' => 'SIGN'],
        'link' => ['short_link' => 'https://example.test/sign'],
        'user' => $accountEmail === null ? null : ['email' => $accountEmail],
    ];
}

/** @return array<string, mixed> a signature of a signer by phone, with the user account it may have */
function byPhone(string $method, ?string $name = null, ?string $accountName = null, ?string $accountEmail = null, ?string $email = null): array
{
    return [
        'name' => $name,
        'email' => $email,
        'delivery_method' => "DELIVERY_METHOD_{$method}",
        'action' => ['name' => 'SIGN'],
        'link' => null,
        'user' => $accountName === null && $accountEmail === null ? null : ['name' => $accountName, 'email' => $accountEmail],
    ];
}

/** @param ?list<mixed> $signatures */
function listedAs(
    ?array $signatures = null,
    string $id = 'document-1',
    ?string $title = 'Contract',
    ?string $createdAt = '2030-01-02T06:04:06Z',
): RemoteRequest {
    return new RemoteRequest(
        new RequestReference('autentique', $id),
        $title,
        Status::Pending,
        null,
        0,
        0,
        0,
        [],
        $createdAt === null ? null : new DateTimeImmutable($createdAt),
        null,
        ['signatures' => $signatures ?? [byEmail('ann@example.com'), byLink('Bob Roe')]],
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

test('the signers have to be the same ones', function (array $signatures, bool $matches): void {
    /** @var list<mixed> $signatures */
    expect(candidatesOf([listedAs($signatures)]) !== [])->toBe($matches);
})->with([
    'another order' => [[byLink('Bob Roe'), byEmail('ann@example.com')], true],
    'another case of the email' => [[byEmail('ANN@Example.com'), byLink('Bob Roe')], true],
    'the provider knows another name of an email signer' => [[byEmail('ann@example.com', 'Ann D.'), byLink('Bob Roe')], true],
    'an email signer that was given a link later' => [[['email' => 'ann@example.com', 'action' => ['name' => 'SIGN'], 'link' => ['short_link' => 'https://example.test/sign']], byLink('Bob Roe')], true],
    'a link signer with an account' => [[byEmail('ann@example.com'), byLink('Bob Roe', 'bob@example.com')], true],
    'a link signer named by the account' => [[byEmail('ann@example.com'), ['email' => null, 'action' => ['name' => 'SIGN'], 'user' => ['name' => 'Bob Roe']]], true],
    'the owner of the account, without an action' => [[byEmail('ann@example.com'), byLink('Bob Roe'), ['email' => 'owner@example.com', 'action' => null]], true],
    'something that is not a signature' => [['text', byEmail('ann@example.com'), byLink('Bob Roe')], true],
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

test('a document without a list of signatures has no signer', function (): void {
    $document = new RemoteRequest(new RequestReference('autentique', 'document-1'), 'Contract', Status::Unknown, null, 0, 0, 0, [], new DateTimeImmutable('2030-01-02T06:04:06Z'), null);

    expect(candidatesOf([$document]))->toBe([]);
});

test('a signer by phone is known by its channel and the name that was sent', function (Signer $signer, array $signature, bool $matches): void {
    /** @var array<string, mixed> $signature */
    expect(candidatesOf([listedAs([$signature])], contractRequest($signer)) !== [])->toBe($matches);
})->with(function (): iterable {
    $phone = '+5511900000000';
    $ann = new Signer(name: ' Ann Doe ', phone: $phone, channel: DeliveryChannel::WhatsApp);
    $nameless = new Signer(phone: $phone, channel: DeliveryChannel::Sms);

    yield 'WhatsApp with a name' => [$ann, byPhone('WHATSAPP', 'Ann Doe'), true];
    yield 'SMS without a name' => [$nameless, byPhone('SMS'), true];
    yield 'user and email filled in' => [$ann, byPhone('WHATSAPP', 'Ann Doe', 'Ann Account', 'ann@example.com', 'ann@example.com'), true];
    yield 'no name sent, one in the account' => [$nameless, byPhone('SMS', null, 'Ann Account', 'ann@example.com'), true];
    yield 'the name only in the account' => [$ann, byPhone('WHATSAPP', null, 'Ann Doe'), false];
    yield 'another name' => [$ann, byPhone('WHATSAPP', 'Bob Roe'), false];
    yield 'SMS where WhatsApp was sent' => [$ann, byPhone('SMS', 'Ann Doe'), false];
    yield 'WhatsApp where SMS was sent' => [$nameless, byPhone('WHATSAPP'), false];
    yield 'a link where a phone was sent' => [$ann, byLink('Ann Doe'), false];
    yield 'a phone where a link was sent' => [new Signer(name: 'Ann Doe'), byPhone('WHATSAPP', 'Ann Doe'), false];
    yield 'an email where a phone was sent' => [$ann, byEmail('ann@example.com', 'Ann Doe'), false];
});

test('signers by phone, email and link are told apart in one document', function (): void {
    $request = contractRequest(
        new Signer(name: 'Ann Doe', phone: '+5511900000000', channel: DeliveryChannel::WhatsApp),
        new Signer(phone: '+5511900000001', channel: DeliveryChannel::Sms),
        new Signer(email: 'bob@example.com'),
        new Signer(name: 'Carol Poe', channel: DeliveryChannel::Link),
    );
    $listed = [byLink('Carol Poe'), byEmail('bob@example.com'), byPhone('SMS'), byPhone('WHATSAPP', 'Ann Doe')];
    $swapped = [byLink('Carol Poe'), byEmail('bob@example.com'), byPhone('WHATSAPP'), byPhone('SMS', 'Ann Doe')];

    expect(candidatesOf([listedAs($listed)], $request))->toBe(['document-1'])
        ->and(candidatesOf([listedAs($swapped)], $request))->toBe([]);
});
