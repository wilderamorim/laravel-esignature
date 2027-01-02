<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Enums\Trust;
use ElePHPant\ESignature\Events\BaseProviderEvent;
use ElePHPant\ESignature\Events\RequestCanceled;

function canceled(): RequestCanceled
{
    return new RequestCanceled(
        'acme',
        'acme:event-1',
        'canceled',
        new RequestReference('acme', 'remote-1'),
        null,
        Trust::SharedSecret,
        remoteRequest(),
        ['email' => 'owner@private.test'],
    );
}

test('a canceled event leaves the raw body out of serialize()', function (): void {
    $serialized = serialize(canceled());
    $restored = unserialize($serialized);
    assert($restored instanceof RequestCanceled);

    assertHidden($serialized, ['owner@private.test']);
    expect($restored)->toBeInstanceOf(BaseProviderEvent::class)
        ->and($restored->raw)->toBe([])
        ->and($restored->dedupKey)->toBe('acme:event-1')
        ->and($restored->request?->reference->id)->toBe(remoteRequest()->reference->id);
});

test('a canceled event masks the raw body in a dump', function (): void {
    assertHidden(dumped(canceled()), ['owner@private.test']);
});
