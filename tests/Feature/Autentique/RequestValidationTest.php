<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\DriverOptions;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueOptions;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use Illuminate\Support\Facades\Date;
use Saloon\Http\Faking\MockClient;

// Each rule of the local validation, through validate() and with nothing sent.

/**
 * A valid request, with what a test changes.
 *
 * @param  list<Document>|null  $documents
 * @param  list<Signer>|null  $signers
 */
function attempt(
    ?array $documents = null,
    ?array $signers = null,
    string $title = 'Agreement',
    ?DriverOptions $options = null,
    ?DateTimeImmutable $expiresAt = null,
): SignatureRequest {
    return new SignatureRequest(
        $title,
        $documents ?? [Document::fromContents('%PDF-1.7', 'contract.pdf')],
        $signers ?? [new Signer(email: 'ann@example.com')],
        null,
        $expiresAt,
        $options,
    );
}

function validate(SignatureRequest $request, int $maxFileBytes = 100): void
{
    $sent = MockClient::global();

    try {
        (new AutentiqueDriver('autentique', ['max_file_bytes' => $maxFileBytes]))->validate($request);
    } finally {
        $sent->assertNothingSent();
    }
}

/** @return list<string> */
function invalidFields(SignatureRequest $request, int $maxFileBytes = 100): array
{
    return array_map(strval(...), array_keys(invalidErrors($request, $maxFileBytes)));
}

/** @return array<string, list<string>> the messages by field */
function invalidErrors(SignatureRequest $request, int $maxFileBytes = 100): array
{
    try {
        validate($request, $maxFileBytes);
    } catch (InvalidRequest $exception) {
        expect($exception->connection)->toBe('autentique');

        return $exception->errors;
    }

    return [];
}

test('a request within the rules is accepted', function (SignatureRequest $accepted): void {
    validate($accepted);

    expect(true)->toBeTrue();
})->with([
    'email' => fn () => attempt(),
    'name alone, by link' => fn () => attempt(signers: [new Signer(name: 'Ann Doe')]),
    'link channel' => fn () => attempt(signers: [new Signer(name: 'Ann Doe', channel: DeliveryChannel::Link)]),
    'email channel with phone' => fn () => attempt(signers: [new Signer(email: 'ann@example.com', phone: '+5511900000000', channel: DeliveryChannel::Email)]),
    'WhatsApp by phone alone' => fn () => attempt(signers: [new Signer(phone: '+5511900000000', channel: DeliveryChannel::WhatsApp)]),
    'WhatsApp with a name' => fn () => attempt(signers: [new Signer(name: 'Ann Doe', phone: '+5511900000000', channel: DeliveryChannel::WhatsApp)]),
    'SMS by phone alone' => fn () => attempt(signers: [new Signer(phone: '+5511900000000', channel: DeliveryChannel::Sms)]),
    'SMS with a name' => fn () => attempt(signers: [new Signer(name: 'Ann Doe', phone: '+5511900000000', channel: DeliveryChannel::Sms)]),
    'a phone with spaces around it' => fn () => attempt(signers: [new Signer(phone: " +5511900000000\n", channel: DeliveryChannel::Sms)]),
    'the shortest phone' => fn () => attempt(signers: [new Signer(phone: '+10000000', channel: DeliveryChannel::Sms)]),
    'the longest phone' => fn () => attempt(signers: [new Signer(phone: '+100000000000000', channel: DeliveryChannel::WhatsApp)]),
    'a plus in the domain' => fn () => attempt(signers: [new Signer(email: 'ann@a+b.example.com')]),
    'every signer ordered' => fn () => attempt(signers: [new Signer(email: 'a@example.com', order: 1), new Signer(email: 'b@example.com', order: 2)]),
    'refusable that stops' => fn () => attempt(options: new AutentiqueOptions(refusable: true, stopOnRejected: true)),
    'not stopping' => fn () => attempt(options: new AutentiqueOptions(stopOnRejected: false)),
    'a deadline ahead' => fn () => attempt(expiresAt: new DateTimeImmutable('+1 day')),
    'a file of the exact limit' => fn () => attempt([Document::fromContents('%PDF-'.str_repeat('a', 95), 'contract.pdf')]),
]);

test('an invalid request is refused, naming the field', function (SignatureRequest $invalid, string $field): void {
    expect(invalidFields($invalid))->toBe([$field]);
})->with([
    'no document' => [fn () => attempt([]), 'documents'],
    'not a PDF' => [fn () => attempt([Document::fromContents('text %PDF-', 'contract.pdf')]), 'documents.0'],
    'too large' => [fn () => attempt([Document::fromContents('%PDF-'.str_repeat('a', 96), 'contract.pdf')]), 'documents.0'],
    'a line break in the file name' => [fn () => attempt([Document::fromContents('%PDF-', "a\r\nb.pdf")]), 'documents.0.name'],
    'a file name ending in a line break' => [fn () => attempt([Document::fromContents('%PDF-', "a.pdf\n")]), 'documents.0.name'],
    'no file name' => [fn () => attempt([Document::fromContents('%PDF-', '')]), 'documents.0.name'],
    'blank title' => [fn () => attempt(title: '   '), 'title'],
    'no signer' => [fn () => attempt(signers: []), 'signers'],
    'a plus in the mailbox' => [fn () => attempt(signers: [new Signer(email: 'ann+test@example.com')]), 'signers.0.email'],
    'phone alone' => [fn () => attempt(signers: [new Signer(phone: '+5511900000000')]), 'signers.0.channel'],
    'email channel without email' => [fn () => attempt(signers: [new Signer(name: 'Ann', channel: DeliveryChannel::Email)]), 'signers.0.email'],
    'link with email' => [fn () => attempt(signers: [new Signer(name: 'Ann', email: 'ann@example.com', channel: DeliveryChannel::Link)]), 'signers.0.channel'],
    'name and phone, no channel' => [fn () => attempt(signers: [new Signer(name: 'Ann', phone: '+5511900000000')]), 'signers.0.channel'],
    'WhatsApp without a phone' => [fn () => attempt(signers: [new Signer(name: 'Ann', channel: DeliveryChannel::WhatsApp)]), 'signers.0.phone'],
    'SMS without a phone' => [fn () => attempt(signers: [new Signer(name: 'Ann', channel: DeliveryChannel::Sms)]), 'signers.0.phone'],
    'WhatsApp with an email' => [fn () => attempt(signers: [new Signer(email: 'ann@example.com', phone: '+5511900000000', channel: DeliveryChannel::WhatsApp)]), 'signers.0.channel'],
    'SMS with an email' => [fn () => attempt(signers: [new Signer(email: 'ann@example.com', phone: '+5511900000000', channel: DeliveryChannel::Sms)]), 'signers.0.channel'],
    'a phone without the plus' => [fn () => attempt(signers: [new Signer(phone: '5511900000000', channel: DeliveryChannel::WhatsApp)]), 'signers.0.phone'],
    'a phone with punctuation' => [fn () => attempt(signers: [new Signer(phone: '+55 11 90000-0000', channel: DeliveryChannel::WhatsApp)]), 'signers.0.phone'],
    'a phone starting with zero' => [fn () => attempt(signers: [new Signer(phone: '+05511900000000', channel: DeliveryChannel::Sms)]), 'signers.0.phone'],
    'a phone too short' => [fn () => attempt(signers: [new Signer(phone: '+1000000', channel: DeliveryChannel::Sms)]), 'signers.0.phone'],
    'a phone too long' => [fn () => attempt(signers: [new Signer(phone: '+1000000000000000', channel: DeliveryChannel::Sms)]), 'signers.0.phone'],
    'two phones in one' => [fn () => attempt(signers: [new Signer(phone: "+5511900000000\n+5511900000000", channel: DeliveryChannel::Sms)]), 'signers.0.phone'],
    'CPF without digits' => [fn () => attempt(signers: [new Signer(email: 'ann@example.com', cpf: 'none')]), 'signers.0.cpf'],
    'order below one' => [fn () => attempt(signers: [new Signer(email: 'ann@example.com', order: 0)]), 'signers.0.order'],
    'deadline in the past' => [fn () => attempt(expiresAt: new DateTimeImmutable('-1 minute')), 'expires_at'],
    'options of another driver' => [fn () => attempt(options: new class implements DriverOptions {}), 'options'],
    'stop without refusable' => [fn () => attempt(options: new AutentiqueOptions(stopOnRejected: true)), 'options.stopOnRejected'],
    'stop with refusable off' => [fn () => attempt(options: new AutentiqueOptions(refusable: false, stopOnRejected: true)), 'options.stopOnRejected'],
]);

test('a signer by link with a blank name and a phone breaks both rules', function (): void {
    $signer = new Signer(name: ' ', phone: '+5511900000000', channel: DeliveryChannel::Link);

    expect(invalidFields(attempt(signers: [$signer])))->toBe(['signers.0.name', 'signers.0.channel']);
});

test('a phone without a channel names the two channels that take it', function (): void {
    $errors = invalidErrors(attempt(signers: [new Signer(phone: '+5511900000000')]));

    expect($errors['signers.0.channel'][0])->toContain('DeliveryChannel::WhatsApp', 'DeliveryChannel::Sms');
});

test('a deadline of this instant is in the past', function (): void {
    Date::setTestNow('2030-01-01T00:00:00Z');

    expect(invalidFields(attempt(expiresAt: new DateTimeImmutable('2030-01-01T00:00:00Z'))))->toBe(['expires_at']);

    Date::setTestNow();
});

test('what Autentique does not do is refused as unsupported', function (SignatureRequest $unsupported, string $feature): void {
    $raised = null;

    try {
        validate($unsupported);
    } catch (UnsupportedFeature $exception) {
        $raised = $exception;
    }

    expect($raised?->feature)->toBe($feature)->and($raised?->connection)->toBe('autentique');
})->with([
    'two documents' => [fn () => attempt([Document::fromContents('%PDF-', 'a.pdf'), Document::fromContents('%PDF-', 'b.pdf')]), 'multiple_documents'],
    'order on some signers only' => [fn () => attempt(signers: [new Signer(email: 'a@example.com', order: 1), new Signer(email: 'b@example.com')]), 'partial_signing_order'],
    'two signers of the same order' => [fn () => attempt(signers: [new Signer(email: 'a@example.com', order: 1), new Signer(email: 'b@example.com', order: 1)]), 'partial_signing_order'],
]);
