<?php

declare(strict_types=1);

use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Testing\FakeAnswer;

test('an answer that was given stays, and the same one can be given again', function (): void {
    $document = remoteRequest();

    expect((new FakeAnswer(SignerStatus::Declined, 'signer-1'))->on($document)->signers)->toBe($document->signers)
        ->and((new FakeAnswer(SignerStatus::Signed, null))->on($document)->signers)->toBe($document->signers);
});

test('another answer and an unknown signer are refused', function (string $signerId, string $message): void {
    expect(fn () => (new FakeAnswer(SignerStatus::Signed, $signerId))->on(remoteRequest()))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    ['signer-1', 'The signer "signer-1" has already answered.'],
    ['signer-9', 'The request has no signer "signer-9".'],
]);
