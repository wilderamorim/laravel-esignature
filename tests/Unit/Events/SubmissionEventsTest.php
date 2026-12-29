<?php

declare(strict_types=1);

use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;

test('a submission event carries the submission and can be serialized', function (string $class): void {
    /** @var class-string<SubmissionStarted|SubmissionStepCompleted|SubmissionRejected> $class */
    $event = new $class(submission(remoteId: 'remote-1', remote: remoteRequest()));
    $serialized = serialize($event);
    $restored = unserialize($serialized);

    assert($restored instanceof SubmissionStarted || $restored instanceof SubmissionStepCompleted || $restored instanceof SubmissionRejected);

    assertHidden($serialized, ['example.test']);
    expect($restored)->toBeInstanceOf($class)
        ->and($restored->submission->toArray())->toBe($event->submission->toArray());
})->with([SubmissionStarted::class, SubmissionStepCompleted::class, SubmissionRejected::class]);
