<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Exceptions\InvalidRequest;

test('a submission survives the trip through an array and through json', function (Submission $submission): void {
    $data = json_decode((string) json_encode($submission->toArray()), true);
    assert(is_array($data));
    /** @var array<string, mixed> $data */
    $restored = Submission::fromArray($data);

    expect($restored->toArray())->toBe($submission->toArray())
        ->and($restored->startedAt->format('U.u P'))->toBe($submission->startedAt->format('U.u P'))
        ->and($restored->remote)->toBeNull();
})->with([
    'before the call' => [fn (): Submission => submission()],
    'completed' => [fn (): Submission => submission(remoteId: 'remote-1', lastStep: 'create', completed: true)],
]);

test('the array and the serialized form hold no signer, link or personal data', function (): void {
    $submission = submission(remoteId: 'remote-1', completed: true, remote: remoteRequest());

    expect(array_keys($submission->toArray()))->toBe(
        ['id', 'connection', 'title', 'document_hashes', 'started_at', 'remote_id', 'last_step', 'completed'],
    );

    $serialized = serialize($submission);

    assertHidden(
        json_encode($submission->toArray()).$serialized,
        ['Ann Doe', 'ann@example.com', 'https://example.test/sign/secret', 'raw-secret'],
    );

    $restored = unserialize($serialized);
    assert($restored instanceof Submission);

    expect($restored->remote)->toBeNull()
        ->and($restored->toArray())->toBe($submission->toArray());
});

test('a submission points to its request only when it has a remote id', function (): void {
    expect(submission()->reference())->toBeNull()
        ->and(submission(remoteId: 'remote-1')->reference())->toEqual(new RequestReference('autentique', 'remote-1'));
});

test('an id confirmed by the application gives a new instance', function (): void {
    $submission = submission(remote: remoteRequest());
    $confirmed = $submission->withRemoteId('remote-9');

    expect($confirmed)->not->toBe($submission)
        ->and($submission->remoteId)->toBeNull()
        ->and($confirmed->remoteId)->toBe('remote-9')
        ->and($confirmed->completed)->toBeFalse()
        ->and($confirmed->remote)->toBeNull()
        ->and(array_diff_assoc(
            array_map(json_encode(...), $confirmed->toArray()),
            array_map(json_encode(...), $submission->toArray()),
        ))->toBe(['remote_id' => '"remote-9"']);
});

test('an array that is not a submission is refused', function (string $key, mixed $value): void {
    $data = submission()->toArray();
    $data[$key] = $value;

    expect(fn (): Submission => Submission::fromArray($data))->toThrow(InvalidRequest::class, $key);
})->with([
    ['id', null],
    ['connection', 1],
    ['title', []],
    ['document_hashes', 'abc'],
    ['document_hashes', [1]],
    ['started_at', 'yesterday'],
    ['remote_id', 5],
    ['last_step', false],
    ['completed', 'no'],
]);

test('an array with a key left out is refused, even where null is accepted', function (string $key): void {
    $data = submission()->toArray();
    unset($data[$key]);

    expect(fn (): Submission => Submission::fromArray($data))->toThrow(InvalidRequest::class, $key);
})->with(['id', 'connection', 'title', 'document_hashes', 'started_at', 'remote_id', 'last_step', 'completed']);

test('a start date that does not exist or holds a null byte is refused', function (string $startedAt): void {
    $data = ['started_at' => $startedAt] + submission()->toArray();

    expect(fn (): Submission => Submission::fromArray($data))->toThrow(InvalidRequest::class, 'started_at');
})->with([
    'null byte' => ["2030-01-02T03:04:05.123456-03:00\0"],
    'day that does not exist' => ['2030-02-31T03:04:05.123456-03:00'],
    'hour that does not exist' => ['2030-01-02T25:04:05.123456-03:00'],
]);
