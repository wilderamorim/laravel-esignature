<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\DriverOptions;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;

test('each fluent method returns a new instance', function (): void {
    $empty = SignatureRequest::make('Contract');
    $document = Document::fromContents('%PDF-', 'contract.pdf');
    $signer = new Signer(name: 'Ann');
    $options = new class implements DriverOptions {};
    $expiresAt = new DateTime('2030-01-02 03:04:05', new DateTimeZone('America/Sao_Paulo'));

    $full = $empty->document($document)->signer($signer)->signer($signer)->message('Please sign')
        ->expiresAt($expiresAt)->options($options);

    expect($full)->not->toBe($empty)
        ->and($empty->documents)->toBe([])
        ->and($empty->signers)->toBe([])
        ->and($empty->message)->toBeNull()
        ->and($empty->expiresAt)->toBeNull()
        ->and($empty->options)->toBeNull()
        ->and($full->title)->toBe('Contract')
        ->and($full->documents)->toBe([$document])
        ->and($full->signers)->toBe([$signer, $signer])
        ->and($full->message)->toBe('Please sign')
        ->and($full->options)->toBe($options)
        ->and($full->expiresAt)->toBeInstanceOf(DateTimeImmutable::class)
        ->and($full->expiresAt?->format(DATE_ATOM))->toBe('2030-01-02T03:04:05-03:00');

    foreach (['document' => $document, 'signer' => $signer, 'message' => 'x', 'expiresAt' => $expiresAt, 'options' => $options] as $method => $value) {
        expect($full->{$method}($value))->not->toBe($full);
    }
});
