<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueOptions;
use ElePHPant\ESignature\Drivers\Autentique\PayloadBuilder;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\Role;

/** @return array<string, mixed> */
function variables(SignatureRequest $request, bool $sandbox = true): array
{
    return (new PayloadBuilder)->variables($request, $sandbox);
}

test('only what was given is sent, besides the sandbox and the file', function (): void {
    $request = SignatureRequest::make('Agreement')->signer(new Signer(email: 'ann@example.com'));

    expect(variables($request))->toBe([
        'sandbox' => true,
        'document' => ['name' => 'Agreement'],
        'signers' => [['email' => 'ann@example.com', 'action' => 'SIGN']],
        'file' => null,
    ]);
});

test('the sandbox is sent when it is false too', function (): void {
    expect(variables(SignatureRequest::make('Agreement'), false)['sandbox'])->toBeFalse();
});

test('every field of a request has its variable', function (): void {
    $request = SignatureRequest::make('Agreement')
        ->message('Please sign.')
        ->expiresAt(new DateTimeImmutable('2030-01-02 23:04:05.678', new DateTimeZone('-03:00')))
        ->options(new AutentiqueOptions(refusable: true, stopOnRejected: false, folderId: 'folder-1'))
        ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com', phone: '+5511900000000', cpf: '000.000.000-00', channel: DeliveryChannel::Email))
        ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link));

    expect(variables($request))->toBe([
        'sandbox' => true,
        'document' => [
            'name' => 'Agreement',
            'message' => 'Please sign.',
            'deadline_at' => '2030-01-03T02:04:05.000Z',
            'refusable' => true,
            'stop_on_rejected' => false,
        ],
        'signers' => [
            ['name' => 'Ann Doe', 'email' => 'ann@example.com', 'phone' => '+5511900000000', 'action' => 'SIGN', 'configs' => ['cpf' => '00000000000']],
            ['name' => 'Bob Roe', 'action' => 'SIGN'],
        ],
        'file' => null,
        'folderId' => 'folder-1',
    ]);
});

test('empty texts are not sent', function (): void {
    $request = SignatureRequest::make('Agreement')
        ->message('')
        ->options(new AutentiqueOptions(folderId: ''))
        ->signer(new Signer(name: '', email: 'ann@example.com', phone: '', cpf: ''));

    expect(variables($request))->toBe([
        'sandbox' => true,
        'document' => ['name' => 'Agreement'],
        'signers' => [['email' => 'ann@example.com', 'action' => 'SIGN']],
        'file' => null,
    ]);
});

test('the texts of a signer are trimmed, and a blank one is not sent', function (): void {
    $request = SignatureRequest::make('Agreement')
        ->signer(new Signer(name: ' Ann Doe ', email: '   ', phone: '  '))
        ->signer(new Signer(email: " ann@example.com\n", phone: ' +5511900000000 '));

    expect(variables($request)['signers'])->toBe([
        ['name' => 'Ann Doe', 'action' => 'SIGN'],
        ['email' => 'ann@example.com', 'phone' => '+5511900000000', 'action' => 'SIGN'],
    ]);
});

test('only a signer by phone has a delivery method', function (): void {
    $request = SignatureRequest::make('Agreement')
        ->signer(new Signer(name: 'Ann Doe', phone: ' +5511900000000 ', channel: DeliveryChannel::WhatsApp))
        ->signer(new Signer(phone: '+5511900000001', channel: DeliveryChannel::Sms))
        ->signer(new Signer(email: 'bob@example.com', phone: '+5511900000002', channel: DeliveryChannel::Email))
        ->signer(new Signer(email: 'carol@example.com'))
        ->signer(new Signer(name: 'Dan Poe', channel: DeliveryChannel::Link));

    expect(variables($request)['signers'])->toBe([
        ['name' => 'Ann Doe', 'phone' => '+5511900000000', 'delivery_method' => 'DELIVERY_METHOD_WHATSAPP', 'action' => 'SIGN'],
        ['phone' => '+5511900000001', 'delivery_method' => 'DELIVERY_METHOD_SMS', 'action' => 'SIGN'],
        ['email' => 'bob@example.com', 'phone' => '+5511900000002', 'action' => 'SIGN'],
        ['email' => 'carol@example.com', 'action' => 'SIGN'],
        ['name' => 'Dan Poe', 'action' => 'SIGN'],
    ]);
});

test('an order makes the document sortable and sorts the signers', function (): void {
    $request = SignatureRequest::make('Agreement')
        ->signer(new Signer(email: 'third@example.com', order: 3))
        ->signer(new Signer(email: 'first@example.com', order: 1))
        ->signer(new Signer(email: 'second@example.com', order: 2));

    $variables = variables($request);

    expect($variables['document'])->toBe(['name' => 'Agreement', 'sortable' => true])
        ->and(array_column((array) $variables['signers'], 'email'))->toBe(['first@example.com', 'second@example.com', 'third@example.com']);
});

test('signers without sequential keys keep their order and go as a list', function (): void {
    $signers = array_filter([
        null,
        new Signer(email: 'second@example.com', order: 2),
        new Signer(email: 'first@example.com', order: 1),
    ]);

    $variables = variables(new SignatureRequest('Agreement', signers: $signers));

    expect($variables['document'])->toBe(['name' => 'Agreement', 'sortable' => true])
        ->and(array_is_list((array) $variables['signers']))->toBeTrue()
        ->and(array_column((array) $variables['signers'], 'email'))->toBe(['first@example.com', 'second@example.com']);
});

test('signers without sequential keys and without order go as a list', function (): void {
    $signers = array_filter([null, new Signer(email: 'ann@example.com')]);

    expect(array_is_list((array) variables(new SignatureRequest('Agreement', signers: $signers))['signers']))->toBeTrue();
});

test('each role has its action', function (Role $role, string $action): void {
    $request = SignatureRequest::make('Agreement')->signer(new Signer(email: 'ann@example.com', role: $role));

    expect(array_column((array) variables($request)['signers'], 'action'))->toBe([$action]);
})->with([
    [Role::Sign, 'SIGN'],
    [Role::Approve, 'APPROVE'],
    [Role::Recognize, 'RECOGNIZE'],
    [Role::Witness, 'SIGN_AS_A_WITNESS'],
    [Role::AcknowledgeReceipt, 'ACKNOWLEDGE_RECEIPT'],
]);
