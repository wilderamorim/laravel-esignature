<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignOptions;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\AddSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\RegisterWebhook;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\SendToSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\UploadDocument;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\PartialSubmission;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Tests\Fixtures\D4Sign\D4SignApi;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

const D4_WEBHOOK = ['webhook' => ['url' => 'https://app.example.test/hooks/d4sign/', 'secret' => D4SignApi::SECRET]];

/**
 * @param  array<string, mixed>  $config
 */
function d4submitFails(array $config = []): ESignatureException
{
    try {
        D4SignApi::driver($config + D4_WEBHOOK)->submit(D4SignApi::request());
    } catch (ESignatureException $exception) {
        expect($exception->getPrevious())->toBeNull();
        assertHidden(
            $exception->getMessage().$exception,
            [D4SignApi::TOKEN, D4SignApi::CRYPT, D4SignApi::SECRET, 'synthetic-contents', 'ann@example.com'],
        );

        return $exception;
    }

    throw new RuntimeException('No exception of the package was thrown.');
}

test('submit sends the four calls, each followed by its event', function (): void {
    $api = D4SignApi::fake();

    $submission = D4SignApi::driver(D4_WEBHOOK)->submit(D4SignApi::request()->message('Please sign.'));

    expect($api->log)->toBe([
        'event:SubmissionStarted:',
        'UploadDocument', 'event:SubmissionStepCompleted:upload',
        'RegisterWebhook', 'event:SubmissionStepCompleted:webhook',
        'AddSigners', 'event:SubmissionStepCompleted:signers',
        'SendToSigners', 'event:SubmissionStepCompleted:send',
    ])
        ->and($api->events[0]->remoteId)->toBeNull()
        ->and($api->events[1]->remoteId)->toBe(D4SignApi::ID)
        ->and($api->events[1]->completed)->toBeFalse()
        ->and($submission->completed)->toBeTrue()
        ->and($submission->remoteId)->toBe(D4SignApi::ID)
        ->and($submission->lastStep)->toBe('send')
        ->and($submission->connection)->toBe('tenant')
        ->and($submission->title)->toBe(D4SignApi::TITLE)
        ->and($submission->documentHashes)->toBe([hash('sha256', D4SignApi::PDF)])
        ->and($api->body(RegisterWebhook::class))->toBe(['url' => 'https://app.example.test/hooks/d4sign/'.D4SignApi::SECRET])
        ->and($api->body(AddSigners::class))->toBe(['signers' => [
            ['email' => 'ann@example.com', 'act' => '1', 'foreign' => '0', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
            ['email' => 'bob@example.com', 'act' => '1', 'foreign' => '0', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
        ]])
        ->and($api->body(SendToSigners::class))->toBe(['skip_email' => '0', 'workflow' => '0', 'message' => 'Please sign.'])
        ->and(array_map(static fn (PendingRequest $pending): string => $pending->createPsrRequest()->getUri()->getPath(), $api->requests))->toBe([
            '/api/v1/documents/'.D4SignApi::SAFE.'/upload',
            '/api/v1/documents/'.D4SignApi::ID.'/webhooks',
            '/api/v1/documents/'.D4SignApi::ID.'/createlist',
            '/api/v1/documents/'.D4SignApi::ID.'/sendtosigner',
        ]);
});

test('the webhook is registered only with a url, and the secret is added when there is one', function (array $webhook, ?string $url): void {
    $api = D4SignApi::fake();

    /** @var array<string, mixed> $webhook */
    D4SignApi::driver(['webhook' => $webhook])->submit(D4SignApi::request());

    expect($api->body(RegisterWebhook::class))->toBe($url === null ? null : ['url' => $url]);
})->with([
    'no url' => [['secret' => D4SignApi::SECRET], null],
    'no secret' => [['url' => 'https://app.example.test/hooks'], 'https://app.example.test/hooks'],
    'empty secret' => [['url' => 'https://app.example.test/hooks', 'secret' => ''], 'https://app.example.test/hooks'],
]);

test('the title is the file name, and the options choose the safe, the folder and the foreign flag', function (): void {
    $api = D4SignApi::fake();
    $title = 'Évora: contrato n.º 7';

    D4SignApi::driver()->submit(
        D4SignApi::request($title)->options(new D4SignOptions('safe-2', 'folder-9', true)),
    );

    $upload = $api->requests[0]->createPsrRequest();
    $body = (string) $upload->getBody();

    expect($upload->getUri()->getPath())->toBe('/api/v1/documents/safe-2/upload')
        ->and($body)->toContain("filename=\"{$title}.pdf\"")
        ->and($body)->toContain(D4SignApi::PDF)
        ->and($body)->toContain('name="uuid_folder"')->toContain('folder-9')
        ->and($body)->not->toContain('local-name')
        ->and($body)->not->toContain('Ann Doe')
        ->and($api->body(AddSigners::class))->toMatchArray(['signers' => [
            ['email' => 'ann@example.com', 'act' => '1', 'foreign' => '1', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
            ['email' => 'bob@example.com', 'act' => '1', 'foreign' => '1', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
        ]]);
});

test('the deadline is the date in the time zone of the connection', function (string $timezone, string $date): void {
    $api = D4SignApi::fake();

    D4SignApi::driver(['timezone' => $timezone, 'folder' => 'folder-1'])->submit(
        D4SignApi::request()->expiresAt(new DateTimeImmutable('2090-03-10 01:00:00 UTC')),
    );

    expect($api->body(SendToSigners::class))->toBe(['skip_email' => '0', 'workflow' => '0', 'sign_limit_date' => $date])
        ->and((string) $api->requests[0]->createPsrRequest()->getBody())->toContain('folder-1');
})->with([['America/Sao_Paulo', '09-03-2090'], ['UTC', '10-03-2090']]);

test('each role has its act', function (Role $role, string $act): void {
    $api = D4SignApi::fake();
    $api->answer(AddSigners::class, MockResponse::make(['message' => D4SignApi::rows(['ann@example.com'])]));
    $request = SignatureRequest::make('Contract')
        ->document(Document::fromContents(D4SignApi::PDF, 'a.pdf'))
        ->signer(new Signer(email: 'ann@example.com', role: $role));

    D4SignApi::driver()->submit($request);

    expect($api->body(AddSigners::class))->toMatchArray(['signers' => [
        ['email' => 'ann@example.com', 'act' => $act, 'foreign' => '0', 'certificadoicpbr' => '0', 'assinatura_presencial' => '0'],
    ]]);
})->with([
    [Role::Sign, '1'], [Role::Approve, '2'], [Role::Recognize, '3'], [Role::Witness, '5'], [Role::AcknowledgeReceipt, '7'],
]);

test('a refused upload creates nothing and is said so', function (int $status, mixed $body, string $class): void {
    $api = D4SignApi::fake()->fails(UploadDocument::class, $status, $body);

    $exception = d4submitFails();

    /** @var class-string<ESignatureException> $class */
    expect($exception)->toBeInstanceOf($class)
        ->and($api->log)->toBe(['event:SubmissionStarted:', 'UploadDocument', 'event:SubmissionRejected:']);
})->with([
    'limit' => [429, '', RateLimited::class],
    'quota' => [401, ['error' => 'tempo limite'], RateLimited::class],
    'key' => [401, ['message' => 'no'], PlanOrPermission::class],
    'safe' => [400, ['message' => 'You do not have permission on that safe'], ProviderRejected::class],
    'not founded' => [400, ['message' => 'File not founded'], ProviderRejected::class],
]);

test('an upload without a clear answer is unknown and is not repeated', function (int $status, mixed $body): void {
    $api = D4SignApi::fake()->fails(UploadDocument::class, $status, $body);

    $exception = d4submitFails();

    expect($exception::class)->toBe(UnknownOutcome::class)
        ->and($exception instanceof UnknownOutcome ? $exception->submission->remoteId : 'x')->toBeNull()
        ->and($api->log)->toBe(['event:SubmissionStarted:', 'UploadDocument']);
})->with([
    [500, ''], [408, ''], [499, ''], [302, ''], [200, ''], [200, 'text'], [200, []],
    [200, ['message' => 'success']], [200, ['uuid' => '']], [200, ['uuid' => '../safes']], [500, ['uuid' => 'abc']],
]);

test('an upload without any answer is unknown', function (): void {
    D4SignApi::fake()->answer(UploadDocument::class, MockResponse::make()->throw(
        fn (PendingRequest $pending) => new FatalRequestException(new RuntimeException(D4SignApi::TOKEN), $pending),
    ));

    expect(d4submitFails()::class)->toBe(UnknownOutcome::class);
});

test('a failure after the upload is always a partial submission', function (
    string $request,
    string $lastStep,
    int $status,
    mixed $body,
    string $reason,
): void {
    $api = D4SignApi::fake()->fails($request, $status, $body);

    $exception = d4submitFails();

    assert($exception instanceof PartialSubmission);
    expect($exception->reason)->toBe($reason)
        ->and($exception->retryAfter)->toBeNull()
        ->and($exception->connection)->toBe('tenant')
        ->and($exception->submission->remoteId)->toBe(D4SignApi::ID)
        ->and($exception->submission->lastStep)->toBe($lastStep)
        ->and($exception->submission->completed)->toBeFalse()
        ->and(end($api->log))->toBe(class_basename($request))
        ->and($api->log)->not->toContain('event:SubmissionRejected:');
})->with([
    'webhook' => [RegisterWebhook::class, 'upload'],
    'signers' => [AddSigners::class, 'webhook'],
    'send' => [SendToSigners::class, 'signers'],
])->with([
    'limit' => [429, '', 'rate_limited'],
    'account' => [403, ['Error' => 'no'], 'account'],
    'refused' => [400, ['message' => 'no'], 'rejected'],
    'not founded' => [400, ['message' => 'File not founded'], 'rejected'],
    'server' => [500, '', 'unknown'],
    'timeout' => [408, '', 'unknown'],
    'empty' => [200, '', 'unknown'],
    'unreadable' => [200, 'text', 'unknown'],
    'an error with a success status' => [200, ['message' => 'no', 'error' => 'no'], 'unknown'],
    'another error key' => [200, ['message' => 'no', 'Error' => 'no'], 'unknown'],
    'no message' => [200, ['status' => false], 'unknown'],
]);

test('a signer list that leaves someone out stops before the invitation', function (array $rows): void {
    $api = D4SignApi::fake()->answer(AddSigners::class, MockResponse::make(['message' => $rows]));

    $exception = d4submitFails();

    assert($exception instanceof PartialSubmission);
    expect($exception->reason)->toBe('rejected')
        ->and($api->log)->not->toContain('SendToSigners');
})->with([
    'an invalid line' => [[...D4SignApi::rows(['ann@example.com']), ['email' => 'bob@example.com', 'status' => 'invalid e-mail', 'error' => '1']]],
    'a line less' => [D4SignApi::rows(['ann@example.com'])],
    'the same line twice' => [D4SignApi::rows(['ann@example.com', 'ann@example.com'])],
    'one line too many that failed' => [[...D4SignApi::rows(), ['status' => 'invalid e-mail']]],
    'a line without success' => [[...D4SignApi::rows(['ann@example.com']), ['email' => 'bob@example.com', 'status' => 'created']]],
    'a line that was not created' => [[...D4SignApi::rows(['ann@example.com']), ['email' => 'bob@example.com', 'success' => '1']]],
    'no line' => [[]],
    'not a line' => [['text', 'text']],
]);

test('the flags of a created line may be numbers, and the email may change case', function (): void {
    D4SignApi::fake()->answer(AddSigners::class, MockResponse::make(['message' => [
        ['email' => 'ANN@example.com', 'status' => 'created', 'success' => 1],
        ['email' => 'bob@example.com', 'status' => 'created', 'success' => '1'],
    ]]));

    expect(D4SignApi::driver()->submit(D4SignApi::request())->completed)->toBeTrue();
});

test('a document already in the signature phase counts as sent', function (): void {
    D4SignApi::fake()->fails(SendToSigners::class, 400, ['message' => 'This file is already in the signature phase']);

    expect(D4SignApi::driver()->submit(D4SignApi::request())->completed)->toBeTrue();
});

test('what a listener throws is not turned into a partial submission', function (): void {
    D4SignApi::fake();
    Illuminate\Support\Facades\Event::listen(
        ElePHPant\ESignature\Events\SubmissionStepCompleted::class,
        fn () => throw new InvalidConfiguration('from the listener'),
    );

    D4SignApi::driver()->submit(D4SignApi::request());
})->throws(InvalidConfiguration::class, 'from the listener');

test('a setting of the later steps that is invalid stops before anything', function (array $config, string $key): void {
    $api = D4SignApi::fake();

    /** @var array<string, mixed> $config */
    $exception = d4submitFails($config);

    expect($exception)->toBeInstanceOf(InvalidConfiguration::class)
        ->and($exception->getMessage())->toContain("\"{$key}\"")
        ->and($api->log)->toBe([]);
})->with([
    [['webhook' => ['url' => 'https://app.example.test', 'secret' => 'a/b']], 'webhook.secret'],
    [['webhook' => ['url' => 'https://app.example.test', 'secret' => ['x']]], 'webhook.secret'],
    [['webhook' => ['url' => 'https://app.example.test', 'secret' => '.']], 'webhook.secret'],
    [['webhook' => ['url' => 'https://app.example.test', 'secret' => '..']], 'webhook.secret'],
    [['timezone' => 'Nowhere/Else'], 'timezone'],
    [['timezone' => 3], 'timezone'],
    [['folder' => 'a/b'], 'folder'],
    [['folder' => 5], 'folder'],
    [['safe' => null], 'safe'],
    [['max_file_bytes' => 0], 'max_file_bytes'],
]);

test('the arguments kept in the trace of the package show no key, secret, file or email', function (string $request): void {
    D4SignApi::fake()->fails($request, 400, ['message' => 'no']);
    $shown = '';

    foreach (d4submitFails()->getTrace() as $frame) {
        if (str_starts_with($frame['class'] ?? '', 'ElePHPant\\ESignature\\Drivers')) {
            $shown .= print_r($frame['args'] ?? [], true);
        }
    }

    assertHidden($shown, [D4SignApi::TOKEN, D4SignApi::CRYPT, D4SignApi::SECRET, 'synthetic-contents', 'ann@example.com']);
})->with([[UploadDocument::class], [RegisterWebhook::class], [AddSigners::class], [SendToSigners::class]]);
