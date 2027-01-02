<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueOptions;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignOptions;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use ElePHPant\ESignature\Facades\ESignature;
use Saloon\Http\Faking\MockClient;

/**
 * @param  list<Signer>|null  $signers
 */
function d4request(string $title = 'Contract', ?array $signers = null, string $contents = '%PDF-1.7'): SignatureRequest
{
    return new SignatureRequest(
        $title,
        [Document::fromContents($contents, 'a.pdf')],
        $signers ?? [new Signer(email: 'ann@example.com')],
    );
}

/** Validation needs no key, and sends nothing. */
function d4validate(SignatureRequest $request): void
{
    ESignature::connection('d4sign')->validate($request);
}

beforeEach(function (): void {
    MockClient::global([]);
});

test('a valid request passes without any setting or call', function (SignatureRequest $request): void {
    d4validate($request);

    expect(true)->toBeTrue();
})->with([
    'plain' => [d4request()],
    'title of 96 bytes' => [d4request(str_repeat('é', 48))],
    'signs that D4Sign keeps' => [d4request("Évora & < > : * ? | % # 'a'  b.v2")],
    'email channel and phone' => [d4request(signers: [new Signer(email: 'a@example.com', phone: '+550000000000', channel: DeliveryChannel::Email)])],
    'options' => [d4request()->options(new D4SignOptions('safe-1', 'folder-1'))],
    'deadline' => [d4request()->expiresAt(new DateTimeImmutable('+1 day'))],
]);

test('what is not valid is refused by field', function (SignatureRequest $request, string $field): void {
    try {
        d4validate($request);
    } catch (InvalidRequest $exception) {
        expect(array_keys($exception->errors))->toBe([$field])
            ->and($exception->connection)->toBe('d4sign');
        assertHidden($exception->getMessage(), ['ann@example.com']);

        return;
    }

    throw new RuntimeException('Nothing was refused.');
})->with([
    'no title' => [d4request(''), 'title'],
    'title of 97 bytes' => [d4request(str_repeat('é', 48).'a'), 'title'],
    'slash' => [d4request('a/b'), 'title'],
    'backslash' => [d4request('a\\b'), 'title'],
    'quote' => [d4request('a"b'), 'title'],
    'line break' => [d4request("a\nb"), 'title'],
    'delete character' => [d4request("a\x7Fb"), 'title'],
    'control of the second block' => [d4request("a\u{85}b"), 'title'],
    'emoji' => [d4request('a 😀'), 'title'],
    'leading space' => [d4request(' a'), 'title'],
    'trailing no-break space' => [d4request("a\u{A0}"), 'title'],
    'not utf-8' => [d4request("a\xFF"), 'title'],
    'message not utf-8' => [d4request()->message("a\xFF"), 'message'],
    'no document' => [new SignatureRequest('Contract', [], [new Signer(email: 'ann@example.com')]), 'documents'],
    'not a pdf' => [d4request(contents: 'text'), 'documents.0'],
    'no signer' => [d4request(signers: []), 'signers'],
    'no email' => [d4request(signers: [new Signer(name: 'Ann')]), 'signers.0.email'],
    'bad email' => [d4request(signers: [new Signer(email: 'not-an-email')]), 'signers.0.email'],
    'same email' => [d4request(signers: [new Signer(email: 'ann@example.com'), new Signer(email: 'ANN@example.com')]), 'signers.1.email'],
    'past deadline' => [d4request()->expiresAt(new DateTimeImmutable('-1 second')), 'expires_at'],
    'options of another driver' => [d4request()->options(new AutentiqueOptions), 'options'],
    'safe with a slash' => [d4request()->options(new D4SignOptions('a/b')), 'options.safe'],
    'folder with a space' => [d4request()->options(new D4SignOptions(folder: 'a b')), 'options.folder'],
]);

test('a document above the limit is refused', function (): void {
    config()->set('esignature.connections.d4sign.max_file_bytes', 9);
    d4validate(d4request(contents: '%PDF-1.70'));

    expect(fn () => d4validate(d4request(contents: '%PDF-1.700')))->toThrow(InvalidRequest::class);
});

test('what D4Sign does not do raises UnsupportedFeature', function (SignatureRequest $request, string $feature): void {
    try {
        d4validate($request);
    } catch (UnsupportedFeature $exception) {
        expect($exception->feature)->toBe($feature);

        return;
    }

    throw new RuntimeException('Nothing was refused.');
})->with([
    'two documents' => [d4request()->document(Document::fromContents('%PDF-', 'b.pdf')), 'multiple_documents'],
    'whatsapp' => [d4request(signers: [new Signer(phone: '+550000000000', channel: DeliveryChannel::WhatsApp)]), 'delivery_channel'],
    'sms' => [d4request(signers: [new Signer(phone: '+550000000000', channel: DeliveryChannel::Sms)]), 'delivery_channel'],
    'link' => [d4request(signers: [new Signer(name: 'Ann', channel: DeliveryChannel::Link)]), 'delivery_channel'],
    'cpf' => [d4request(signers: [new Signer(email: 'ann@example.com', cpf: '000.000.000-00')]), 'signer_cpf'],
    'order' => [d4request(signers: [new Signer(email: 'ann@example.com', order: 1)]), 'signing_order'],
]);
