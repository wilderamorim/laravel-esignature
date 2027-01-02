<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignOptions;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\AddSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\ListSafe;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\RemoveSigner;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PartialSubmission;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Tests\Fixtures\D4Sign\D4SignApi;
use ElePHPant\ESignature\Tests\Fixtures\D4Sign\Payloads;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * @param  list<array<string, mixed>>  $rows
 */
function d4existing(int|string $statusId, array $rows = []): D4SignApi
{
    return D4SignApi::fake()->answer(GetDocument::class, MockResponse::make([
        Payloads::document(['statusId' => $statusId, 'list' => $rows === [] ? null : $rows]),
    ]));
}

/**
 * @return array<string, mixed>
 */
function d4row(string $email, string $key, string $signed = '0', string $type = '1'): array
{
    return Payloads::signer(['email' => $email, 'key_signer' => $key, 'signed' => $signed, 'type' => $type]);
}

function d4resumeFails(?Submission $submission = null, ?SignatureRequest $request = null): ESignatureException
{
    try {
        D4SignApi::driver()->resume($submission ?? D4SignApi::submission(), $request ?? D4SignApi::request());
    } catch (ESignatureException $exception) {
        assertHidden($exception->getMessage().$exception, [D4SignApi::TOKEN, D4SignApi::CRYPT, 'synthetic-contents']);

        return $exception;
    }

    throw new RuntimeException('No exception of the package was thrown.');
}

test('another request than the one submitted is refused without any call', function (string $title, string $hash): void {
    $api = D4SignApi::fake();
    $submission = new Submission('id', 'tenant', $title, [$hash], new DateTimeImmutable, D4SignApi::ID);

    expect(d4resumeFails($submission))->toBeInstanceOf(InvalidRequest::class)
        ->and($api->log)->toBe([]);
})->with([
    'title' => ['Other', hash('sha256', D4SignApi::PDF)],
    'file' => [D4SignApi::TITLE, hash('sha256', 'other')],
]);

test('without a remote id the documents with the expected name are candidates, and nothing is written', function (): void {
    $api = D4SignApi::fake()->answer(
        ListSafe::class,
        MockResponse::make([
            ['total_documents' => 4, 'current_page' => 1, 'total_pages' => '2'],
            ['uuidDoc' => 'sent', 'nameDoc' => 'Service agreement 2030-017 pdf', 'statusId' => '3'],
            ['uuidDoc' => 'other', 'nameDoc' => 'Service agreement 2030-017'],
            ['uuidDoc' => '', 'nameDoc' => 'Service agreement 2030-017 pdf'],
        ]),
        MockResponse::make([
            ['uuidDoc' => 'cancelled', 'nameDoc' => 'Service agreement 2030-017 pdf', 'statusId' => '6'],
            ['current_page' => 2, 'total_pages' => 2],
            'text',
        ]),
    );

    $exception = d4resumeFails(D4SignApi::submission(null));

    assert($exception instanceof UnknownOutcome);
    expect($exception::class)->toBe(UnknownOutcome::class)
        ->and($exception->candidates)->toEqual([
            new RequestReference('tenant', 'sent'),
            new RequestReference('tenant', 'cancelled'),
        ])
        ->and($exception->getMessage())->not->toContain('pages')
        ->and($api->log)->toBe(['ListSafe', 'ListSafe'])
        ->and(array_map(static fn (PendingRequest $pending) => $pending->query()->get('pg'), $api->requests))->toBe([1, 2])
        ->and($api->requests[0]->createPsrRequest()->getUri()->getPath())->toBe('/api/v1/documents/'.D4SignApi::SAFE.'/safe');
});

test('the safe of the request is the one listed, and no candidate still raises UnknownOutcome', function (): void {
    $api = D4SignApi::fake();

    $exception = d4resumeFails(D4SignApi::submission(null), D4SignApi::request()->options(new D4SignOptions('safe-2')));

    expect($exception instanceof UnknownOutcome ? $exception->candidates : null)->toBe([]);

    expect($api->requests[0]->createPsrRequest()->getUri()->getPath())->toBe('/api/v1/documents/safe-2/safe');
});

test('only ten pages are read, and the message says when there were more', function (int $pages, bool $cut): void {
    $api = D4SignApi::fake()->answer(ListSafe::class, MockResponse::make([['total_pages' => $pages]]));

    $exception = d4resumeFails(D4SignApi::submission(null));

    expect($api->calls())->toHaveCount(10)
        ->and(str_contains($exception->getMessage(), 'Only the first 10 pages'))->toBe($cut);
})->with([[10, false], [11, true]]);

test('a list of the safe that cannot be read is not an empty one', function (int $status, mixed $body, string $class): void {
    $api = D4SignApi::fake()->fails(ListSafe::class, $status, $body);

    /** @var class-string<ESignatureException> $class */
    expect(d4resumeFails(D4SignApi::submission(null)))->toBeInstanceOf($class)
        ->and($api->calls())->toBe(['ListSafe']);
})->with([
    'no pagination item' => [200, [['uuidDoc' => 'a']], ProviderUnavailable::class],
    'empty' => [200, '', ProviderUnavailable::class],
    'nothing' => [200, [], ProviderUnavailable::class],
    'not a list' => [200, ['a' => ['total_pages' => 1]], ProviderUnavailable::class],
    'error status with a list' => [500, [['total_pages' => 1]], ProviderUnavailable::class],
    'quota' => [429, '', RateLimited::class],
    'key' => [401, ['message' => 'no'], PlanOrPermission::class],
    'refused' => [400, ['message' => 'File not founded'], ProviderRejected::class],
]);

test('a document with another name is refused before any write', function (): void {
    $api = D4SignApi::fake()->answer(GetDocument::class, MockResponse::make([
        Payloads::document(['nameDoc' => 'Other pdf']),
    ]));

    $exception = d4resumeFails();

    assert($exception instanceof InvalidRequest);
    expect($exception->errors)->toHaveKey('remote_id')
        ->and($api->log)->toBe(['GetDocument']);
});

test('a document that was not sent receives what is missing and is sent', function (int|string $statusId): void {
    $api = d4existing($statusId);

    $submission = D4SignApi::driver(['webhook' => ['url' => 'https://app.example.test']])
        ->resume(D4SignApi::submission(), D4SignApi::request());

    expect($api->log)->toBe([
        'GetDocument',
        'RegisterWebhook', 'event:SubmissionStepCompleted:webhook',
        'AddSigners', 'event:SubmissionStepCompleted:signers',
        'SendToSigners', 'event:SubmissionStepCompleted:send',
    ])
        ->and($submission->completed)->toBeTrue()
        ->and($submission->id)->toBe('01JG00000000000000000000AA');
})->with([1, '2']);

test('only the emails that are not on the document are added', function (): void {
    $api = d4existing('2', [d4row('ANN@example.com', 'k1'), d4row('extra@example.com', 'k2'), d4row('extra@example.com', 'k3')])
        ->answer(AddSigners::class, MockResponse::make(['message' => D4SignApi::rows(['bob@example.com'])]));

    D4SignApi::driver()->resume(D4SignApi::submission(), D4SignApi::request());

    expect($api->body(AddSigners::class))->toMatchArray(['signers' => [
        ['email' => 'bob@example.com', 'act' => '1', 'foreign' => '0', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
    ]])
        ->and($api->calls())->toBe(['GetDocument', 'AddSigners', 'SendToSigners']);
});

test('after a partial submission, the corrected email is the only one added', function (): void {
    $api = d4existing('2', [d4row('ann@example.com', 'k1')])
        ->answer(AddSigners::class, MockResponse::make(['message' => D4SignApi::rows(['bob@example.org'])]));
    $request = D4SignApi::request();
    $corrected = $request->signer(new Signer(email: 'bob@example.org'));
    $corrected = new SignatureRequest(
        $request->title,
        $request->documents,
        [$corrected->signers[0], $corrected->signers[2]],
    );

    D4SignApi::driver()->resume(D4SignApi::submission(), $corrected);

    expect($api->body(AddSigners::class))->toMatchArray(['signers' => [
        ['email' => 'bob@example.org', 'act' => '1', 'foreign' => '0', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
    ]]);
});

test('repeated lines of a requested signer are removed before sending', function (): void {
    $api = d4existing('2', [
        d4row('ann@example.com', 'k1'), d4row('ann@example.com', 'k2'), d4row('ann@example.com', 'k3'),
        d4row('bob@example.com', 'k4'),
    ]);

    D4SignApi::driver()->resume(D4SignApi::submission(), D4SignApi::request());

    expect($api->calls())->toBe(['GetDocument', 'RemoveSigner', 'RemoveSigner', 'SendToSigners'])
        ->and($api->body(RemoveSigner::class))->toBe(['email-signer' => 'ann@example.com', 'key-signer' => 'k2'])
        ->and((string) $api->requests[2]->createPsrRequest()->getBody())->toContain('k3');
});

test('an email that is on the document with another role stops before any write', function (array $rows): void {
    /** @var list<array<string, mixed>> $rows */
    $api = d4existing('2', $rows);

    $exception = d4resumeFails();

    assert($exception instanceof PartialSubmission);
    expect($exception->reason)->toBe('unknown')
        ->and($api->log)->toBe(['GetDocument']);
})->with([
    'only the other role' => [[d4row('ann@example.com', 'k1', type: '2')]],
    'both roles' => [[d4row('ann@example.com', 'k1'), d4row('ann@example.com', 'k2', type: '5')]],
]);

test('the role of a line may be a number', function (): void {
    $api = d4existing('2', [Payloads::signer(['type' => 1]), d4row('bob@example.com', 'k2')]);

    D4SignApi::driver()->resume(D4SignApi::submission(), D4SignApi::request());

    expect($api->calls())->toBe(['GetDocument', 'SendToSigners']);
});

test('a witness is found by its act', function (): void {
    $api = d4existing('2', [d4row('ann@example.com', 'k1', type: '5')]);
    $request = new SignatureRequest(
        D4SignApi::TITLE,
        D4SignApi::request()->documents,
        [new Signer(email: 'ann@example.com', role: Role::Witness)],
    );

    D4SignApi::driver()->resume(D4SignApi::submission(), $request);

    expect($api->calls())->toBe(['GetDocument', 'SendToSigners']);
});

test('a document that was already sent is only cleaned and concluded', function (string $statusId): void {
    $api = d4existing($statusId, [
        d4row('ann@example.com', 'k1'), d4row('ann@example.com', 'k2', '1'), d4row('ann@example.com', 'k3', '1'),
        d4row('extra@example.com', 'k4'), d4row('extra@example.com', 'k5'),
    ]);

    $submission = D4SignApi::driver(['webhook' => ['url' => 'https://app.example.test']])
        ->resume(D4SignApi::submission(), D4SignApi::request());

    expect($api->log)->toBe(['GetDocument', 'RemoveSigner', 'event:SubmissionStepCompleted:send'])
        ->and($api->body(RemoveSigner::class))->toBe(['email-signer' => 'ann@example.com', 'key-signer' => 'k1'])
        ->and($submission->completed)->toBeTrue()
        ->and($submission->lastStep)->toBe('send');
})->with(['3', '4']);

test('a completed submission of a sent document announces nothing', function (): void {
    $api = d4existing('3', [d4row('ann@example.com', 'k1')]);

    D4SignApi::driver()->resume(D4SignApi::submission(completed: true), D4SignApi::request());

    expect($api->log)->toBe(['GetDocument']);
});

test('a line without a key cannot be removed', function (): void {
    $api = d4existing('3', [d4row('ann@example.com', 'k1'), Payloads::signer(['key_signer' => null])]);

    D4SignApi::driver()->resume(D4SignApi::submission(), D4SignApi::request());

    expect($api->calls())->toBe(['GetDocument']);
});

test('a removal that fails is a partial submission', function (string $statusId): void {
    $api = d4existing($statusId, [d4row('ann@example.com', 'k1'), d4row('ann@example.com', 'k2'), d4row('bob@example.com', 'k3')])
        ->fails(RemoveSigner::class, 401, ['error' => 'tempo limite']);

    $exception = d4resumeFails();

    assert($exception instanceof PartialSubmission);
    expect($exception->reason)->toBe('rate_limited')
        ->and($api->calls())->toBe(['GetDocument', 'RemoveSigner']);
})->with(['2', '3']);

test('a cancelled document has nothing to resume', function (): void {
    $api = d4existing('6');

    $exception = d4resumeFails();

    assert($exception instanceof ProviderRejected);
    expect($exception->codes)->toBe(['canceled'])
        ->and($api->log)->toBe(['GetDocument']);
});

test('a state that does not allow resuming asks for the panel', function (mixed $statusId): void {
    /** @var string $statusId */
    $api = d4existing($statusId);

    $exception = d4resumeFails();

    assert($exception instanceof PartialSubmission);
    expect($exception->reason)->toBe('unknown')
        ->and($exception->submission->remoteId)->toBe(D4SignApi::ID)
        ->and($api->log)->toBe(['GetDocument']);
})->with(['5', '7', '9']);

test('signers that cannot be read write nothing', function (): void {
    $api = D4SignApi::fake()->answer(GetDocument::class, MockResponse::make([
        Payloads::document(['statusId' => '2', 'list' => Payloads::signer()]),
    ]));

    expect(d4resumeFails())->toBeInstanceOf(ProviderUnavailable::class)
        ->and($api->log)->toBe(['GetDocument']);
});

test('the email of the request may change case, and a signed flag may be a number', function (): void {
    $api = d4existing('3', [d4row('ann@example.com', 'k1'), Payloads::signer(['key_signer' => 'k2', 'signed' => 1])]);
    $request = new SignatureRequest(
        D4SignApi::TITLE,
        D4SignApi::request()->documents,
        [new Signer(email: 'Ann@Example.com')],
    );

    D4SignApi::driver()->resume(D4SignApi::submission(), $request);

    expect($api->body(RemoveSigner::class))->toBe(['email-signer' => 'Ann@Example.com', 'key-signer' => 'k1']);
});
