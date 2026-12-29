<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use PHPUnit\Framework\Assert;

test('a signer needs a name, an email or a phone', function (?string $name, ?string $email, ?string $phone, ?string $cpf): void {
    try {
        new Signer($name, $email, $phone, $cpf);
        Assert::fail('Nothing was thrown.');
    } catch (InvalidRequest $exception) {
        expect($exception->errors)->toHaveKey('signer')
            ->and($exception->connection)->toBeNull();
    }
})->with([
    'nothing' => [null, null, null, null],
    'empty strings' => ['', ' ', '', null],
    'only a cpf' => [null, null, null, '00000000000'],
]);

test('any of the three is enough', function (?string $name, ?string $email, ?string $phone): void {
    expect((new Signer($name, $email, $phone))->role)->toBe(Role::Sign);
})->with([
    ['Ann', null, null],
    [null, 'ann@example.com', null],
    [null, null, '+5511900000000'],
]);

test('a dump masks the personal data and keeps the rest', function (): void {
    $signer = new Signer(name: 'Ann Doe', email: 'ann@example.com', phone: '+5511900000000', cpf: '11122233344', order: 2);

    assertHidden(dumped($signer), ['Ann Doe', 'ann@example.com', '+5511900000000', '11122233344']);

    expect($signer->__debugInfo())->toMatchArray(['name' => '********', 'order' => 2, 'role' => Role::Sign])
        ->and((new Signer(name: 'Ann'))->__debugInfo()['email'])->toBeNull();
});
