<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RemoteRequest;

test('a dump masks the raw answer, the signing link and the personal data', function (): void {
    $remote = remoteRequest();

    $dump = dumped($remote);

    assertHidden($dump, ['Ann Doe', 'ann@example.com', 'https://example.test/sign/secret', 'raw-secret', 'I changed my mind']);
    expect($dump)->toContain('Contract', 'signer-1');
});

test('the raw answer is not serialized', function (): void {
    $remote = remoteRequest();
    $serialized = serialize($remote);

    expect($serialized)->not->toContain('raw-secret');

    $restored = unserialize($serialized);

    assert($restored instanceof RemoteRequest);

    expect($restored->raw)->toBe([])
        ->and($restored->signers)->toEqual($remote->signers)
        ->and($restored->status)->toBe($remote->status)
        ->and($restored->createdAt)->toEqual($remote->createdAt);
});
