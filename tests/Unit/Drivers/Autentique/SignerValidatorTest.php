<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\SignerValidator;
use ElePHPant\ESignature\Enums\DeliveryChannel;

test('each field of a signer has at most one message, in one order', function (Signer $signer, array $fields): void {
    expect(array_keys((new SignerValidator)->errors($signer)))->toBe($fields);
})->with([
    'by email without one' => [fn (): Signer => new Signer(name: 'Ann', channel: DeliveryChannel::Email), ['email']],
    'a phone alone' => [fn (): Signer => new Signer(phone: '+5511900000000'), ['channel']],
    'by link with a contact and no name' => [fn (): Signer => new Signer(email: 'a@example.com', channel: DeliveryChannel::Link), ['name', 'channel']],
    'by WhatsApp with an email and a short phone' => [
        fn (): Signer => new Signer(email: 'a+1@example.com', phone: '11', channel: DeliveryChannel::WhatsApp),
        ['email', 'phone', 'channel'],
    ],
    'a CPF without digits and an order of zero' => [fn (): Signer => new Signer(email: 'a@example.com', cpf: 'abc', order: 0), ['cpf', 'order']],
]);
