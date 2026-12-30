<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueConnector;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueOptions;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\DownloadFile;
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\SearchDocuments;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\DownloadTooLarge;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Payloads;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\StreamInterface;
use Saloon\Data\MultipartValue;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\Response;
use Saloon\Repositories\Body\JsonBodyRepository;
use Saloon\Repositories\Body\MultipartBodyRepository;

const TOKEN = 'autentique-secret-token';

beforeEach(function (): void {
    config()->set('esignature.connections.autentique.token', TOKEN);
    config()->set('esignature.connections.autentique.sandbox', true);
});

/** @param array<string, mixed> $config */
function autentique(array $config = []): Driver
{
    return ESignature::build($config + (array) config('esignature.connections.autentique'), 'tenant');
}

function agreement(): SignatureRequest
{
    return SignatureRequest::make('Service agreement 2030-017')
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(email: 'ann@example.com'));
}

/**
 * @param  array<mixed>|string  $body
 * @param  array<string, string>  $headers
 */
function answer(array|string $body = [], int $status = 200, array $headers = []): MockClient
{
    return MockClient::global([CreateDocument::class => MockResponse::make($body, $status, $headers)]);
}

/** @return ArrayObject<int, SubmissionStarted|SubmissionStepCompleted|SubmissionRejected> */
function dispatched(): ArrayObject
{
    /** @var ArrayObject<int, SubmissionStarted|SubmissionStepCompleted|SubmissionRejected> $events */
    $events = new ArrayObject;

    foreach ([SubmissionStarted::class, SubmissionStepCompleted::class, SubmissionRejected::class] as $class) {
        Event::listen($class, static fn (SubmissionStarted|SubmissionStepCompleted|SubmissionRejected $event) => $events->append($event));
    }

    return $events;
}

/**
 * @param  ArrayObject<int, SubmissionStarted|SubmissionStepCompleted|SubmissionRejected>  $events
 * @return list<string>
 */
function names(ArrayObject $events): array
{
    return array_values(array_map(static fn (object $event): string => class_basename($event), $events->getArrayCopy()));
}

/**
 * @template T of ESignatureException
 *
 * @param  class-string<T>  $class
 * @return T
 */
function failure(Closure $call, string $class = ESignatureException::class): ESignatureException
{
    try {
        $call();
    } catch (ESignatureException $exception) {
        // Nothing of the HTTP layer, the token or the address leaves the driver.
        expect($exception->getPrevious())->toBeNull();
        assertHidden($exception->getMessage(), [TOKEN, 'https://']);
        expect($exception)->toBeInstanceOf($class);

        /** @var T $exception */
        return $exception;
    }

    throw new RuntimeException('No exception of the package was thrown.');
}

/**
 * @return array{array{query: string, variables: array<string, mixed>}, array<string, MultipartValue>}
 */
function sentVariables(PendingRequest $pending): array
{
    $body = $pending->body();
    assert($body instanceof MultipartBodyRepository);
    $parts = [];

    foreach ($body->all() as $part) {
        $parts[$part->name] = $part;
    }

    $operations = $parts['operations']->value;
    assert(is_string($operations));
    /** @var array{query: string, variables: array<string, mixed>} $decoded */
    $decoded = json_decode($operations, true);

    return [$decoded, $parts];
}

test('the autentique driver is registered and needs no token to validate', function (): void {
    config()->set('esignature.connections.autentique.token', null);
    config()->set('esignature.connections.autentique.sandbox', null);
    $sent = MockClient::global();

    ESignature::validate(agreement());

    expect(ESignature::connection())->toBeInstanceOf(AutentiqueDriver::class)
        ->and(ESignature::connection()->connection())->toBe('autentique');
    $sent->assertNothingSent();
});

test('a submission creates the document and reports it', function (): void {
    $mock = answer(Payloads::created());
    $events = dispatched();

    $submission = autentique()->submit(agreement());

    expect($submission->completed)->toBeTrue()
        ->and($submission->remoteId)->toBe('document-1')
        ->and($submission->lastStep)->toBe('create')
        ->and($submission->connection)->toBe('tenant')
        ->and($submission->title)->toBe('Service agreement 2030-017')
        ->and($submission->documentHashes)->toBe([hash('sha256', '%PDF-1.7 contract')])
        ->and($submission->remote?->status)->toBe(Status::Pending)
        ->and($submission->remote?->reference->connection)->toBe('tenant')
        ->and(names($events))->toBe(['SubmissionStarted', 'SubmissionStepCompleted'])
        ->and($events[0]?->submission->remoteId)->toBeNull()
        ->and($events[0]?->submission->completed)->toBeFalse()
        ->and($events[0]?->submission->id)->toBe($submission->id);
    $mock->assertSentCount(1);
});

test('the request is the multipart mutation with the token, the sandbox and the file', function (mixed $setting, bool $sandbox): void {
    $mock = answer(Payloads::created());

    autentique(['sandbox' => $setting])->submit(agreement());

    $mock->assertSent(function (CreateDocument $request, Response $response) use ($sandbox): bool {
        $pending = $response->getPendingRequest();
        [$operations, $parts] = sentVariables($pending);

        expect($operations['variables']['sandbox'])->toBe($sandbox)
            ->and($operations['variables']['file'])->toBeNull()
            ->and($operations['variables']['document'])->toBe(['name' => 'Service agreement 2030-017'])
            ->and($operations['query'])->toContain('createDocument(sandbox: $sandbox')
            ->and($parts['map']->value)->toBe('{"file":["variables.file"]}')
            ->and($parts['file']->value)->toBe('%PDF-1.7 contract')
            ->and($parts['file']->filename)->toBe('contract.pdf')
            ->and($pending->getUrl())->toBe('https://api.autentique.com.br/v2/graphql')
            ->and($pending->headers()->get('Authorization'))->toBe('Bearer '.TOKEN)
            ->and($pending->getMethod()->value)->toBe('POST')
            ->and($pending->config()->get('allow_redirects'))->toBeFalse()
            ->and($pending->config()->get('timeout'))->toBe(60.0)
            ->and($pending->config()->get('connect_timeout'))->toBe(10.0);

        return true;
    });
})->with([[true, true], ['true', true], ['1', true], [false, false], ['false', false], [0, false]]);

test('a connection without a usable setting is refused before anything happens', function (array $config): void {
    $sent = MockClient::global();
    $events = dispatched();

    /** @var array<string, mixed> $config */
    $exception = failure(fn () => autentique($config)->submit(agreement()));

    expect($exception)->toBeInstanceOf(InvalidConfiguration::class)
        ->and($exception->connection)->toBe('tenant')
        ->and($events)->toHaveCount(0);
    $sent->assertNothingSent();
})->with([
    'no sandbox' => [['sandbox' => null]],
    'empty sandbox' => [['sandbox' => '']],
    'blank sandbox' => [['sandbox' => '  ']],
    'unreadable sandbox' => [['sandbox' => 'maybe']],
    'sandbox as a list' => [['sandbox' => [true]]],
    'plain http' => [['endpoint' => 'http://api.autentique.com.br/v2/graphql']],
    'no host' => [['endpoint' => 'https://']],
    'endpoint that is not a text' => [['endpoint' => 5]],
    'no token' => [['token' => null]],
    'empty token' => [['token' => '']],
    'token with a line break' => [['token' => "abc\n"]],
    'timeout that is not a number' => [['timeout' => 'soon']],
    'zero connect timeout' => [['connect_timeout' => 0]],
]);

test('the file limit comes from the connection', function (): void {
    $sent = MockClient::global();

    expect(fn () => autentique(['max_file_bytes' => 5])->submit(agreement()))->toThrow(InvalidRequest::class)
        ->and(fn () => autentique(['max_file_bytes' => -1])->validate(agreement()))->toThrow(InvalidConfiguration::class);
    $sent->assertNothingSent();
});

test('a text that is not UTF-8 is refused before the submission starts', function (): void {
    $sent = MockClient::global();
    $events = dispatched();
    $request = SignatureRequest::make("Agreement \xB1")
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(email: 'ann@example.com'));

    expect(failure(fn () => autentique()->submit($request)))->toBeInstanceOf(InvalidRequest::class)
        ->and($events)->toHaveCount(0);
    $sent->assertNothingSent();
});

test('nothing is sent when a listener of SubmissionStarted fails', function (): void {
    $sent = MockClient::global();
    Event::listen(SubmissionStarted::class, static fn () => throw new RuntimeException('not stored'));

    expect(fn () => autentique()->submit(agreement()))->toThrow(RuntimeException::class, 'not stored');
    $sent->assertNothingSent();
});

test('a listener of SubmissionStepCompleted that fails makes submit() fail with the document already created', function (): void {
    $mock = answer(Payloads::created());
    Event::listen(SubmissionStepCompleted::class, static fn () => throw new RuntimeException('not stored'));

    expect(fn () => autentique()->submit(agreement()))->toThrow(RuntimeException::class, 'not stored');
    $mock->assertSentCount(1);
});

test('a document list without the key 0 is sent', function (): void {
    answer(Payloads::created());
    $documents = array_filter([null, Document::fromContents('%PDF-1.7 contract', 'contract.pdf')]);
    $request = new SignatureRequest('Agreement', $documents, [new Signer(email: 'ann@example.com')]);

    expect(autentique()->submit($request)->remoteId)->toBe('document-1');
});

test('an id in the answer is a success, whatever else it says', function (int $status): void {
    answer(Payloads::created() + ['errors' => [['message' => 'unauthorized']]], $status);

    expect(autentique()->submit(agreement())->remoteId)->toBe('document-1');
})->with([200, 500]);

test('a certain refusal is announced and raised', function (array|string $body, int $status, string $class): void {
    $mock = answer($body, $status, ['Retry-After' => '21']);
    $events = dispatched();

    $exception = failure(fn () => autentique()->submit(agreement()));

    expect($exception::class)->toBe($class)
        ->and($exception->connection)->toBe('tenant')
        ->and(names($events))->toBe(['SubmissionStarted', 'SubmissionRejected'])
        ->and($events[1]?->submission->id)->toBe($events[0]?->submission->id);
    $mock->assertSentCount(1);
})->with([
    'rate limit' => [['message' => 'Too Many Attempts.'], 429, RateLimited::class],
    'unauthenticated' => [['message' => 'Unauthenticated.'], 401, PlanOrPermission::class],
    'forbidden' => ['', 403, PlanOrPermission::class],
    'bad request' => ['', 400, ProviderRejected::class],
    'validation' => [Payloads::invalid(['file' => ['required']]), 200, InvalidRequest::class],
    'no credits' => [['errors' => [['message' => 'unavailable_credits']], 'data' => null], 200, PlanOrPermission::class],
    'type error' => [['errors' => [['message' => 'Variable "$signers" got invalid value.']]], 200, ProviderRejected::class],
]);

test('the seconds to wait are reported', function (): void {
    answer(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '21']);

    expect(failure(fn () => autentique()->submit(agreement()), RateLimited::class)->retryAfter)->toBe(21);
});

test('an answer that proves nothing leaves the outcome unknown, with one call only', function (array|string $body, int $status): void {
    $mock = answer($body, $status);
    $events = dispatched();

    $exception = failure(fn () => autentique()->submit(agreement()), UnknownOutcome::class);

    expect($exception->submission->completed)->toBeFalse()
        ->and($exception->submission->remoteId)->toBeNull()
        ->and($exception->submission->id)->toBe($events[0]?->submission->id)
        ->and($exception->connection)->toBe('tenant')
        ->and(names($events))->toBe(['SubmissionStarted']);
    $mock->assertSentCount(1);
})->with([
    'server error' => ['', 500],
    'gateway timeout' => ['<html></html>', 504],
    'request timeout' => ['', 408],
    'client closed request' => ['', 499],
    'redirect' => ['', 302],
    'unreadable body' => ['<html></html>', 200],
    'empty answer' => [[], 200],
    'empty id' => [['data' => ['createDocument' => ['id' => '']]], 200],
    'id that is not a text' => [['data' => ['createDocument' => ['id' => 5]]], 200],
    'data that is not an object' => [['data' => 'x'], 200],
]);

test('a timeout or any other failure of the client leaves the outcome unknown', function (Closure $failure): void {
    MockClient::global([CreateDocument::class => MockResponse::make()->throw($failure)]);
    $events = dispatched();

    $exception = failure(fn () => autentique()->submit(agreement()));

    expect($exception)->toBeInstanceOf(UnknownOutcome::class)
        ->and(names($events))->toBe(['SubmissionStarted']);
})->with([
    'timeout' => [fn (PendingRequest $pending) => new FatalRequestException(new Exception('timeout '.TOKEN), $pending)],
    'a middleware of the application' => [fn () => new RuntimeException('boom '.TOKEN)],
]);

test('a submission without a mock does not leave the machine', function (): void {
    expect(fn () => autentique()->submit(agreement()))->toThrow(StrayRequestException::class);
});

test('no dump shows the token or the webhook secrets', function (): void {
    $driver = autentique(['webhook' => ['secrets' => ['webhook-secret']]]);
    $connector = new AutentiqueConnector('https://example.test', TOKEN, 1, 1);
    $cloner = new Symfony\Component\VarDumper\Cloner\VarCloner;
    $dumper = new Symfony\Component\VarDumper\Dumper\CliDumper;

    foreach ([$driver, $connector] as $object) {
        $text = dumped($object).var_export($object, true).$dumper->dump($cloner->cloneVar($object), true).json_encode($object);

        assertHidden($text, [TOKEN, 'webhook-secret']);
    }
});

test('the fake validates as Autentique does', function (): void {
    config()->set('esignature.connections.autentique.token', null);
    $fake = ESignature::fake();
    $plus = SignatureRequest::make('Agreement')
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(email: 'ann+x@example.com'));

    expect(fn () => ESignature::submit($plus))->toThrow(InvalidRequest::class);
    $fake->assertNothingSubmitted();

    ESignature::submit(agreement());
    $fake->assertSubmittedCount(1);
});

// Encoded characters and a key without a value, which a rebuilt query string would change.
const FILE_URL = 'https://files.example.test/a%20b/signed.pdf?X-Signature=file-secret%2F%2B&expires=1&flag';

/** @param array<string, mixed> $overrides of the document */
function found(array $overrides = []): MockResponse
{
    return MockResponse::make(Payloads::found($overrides));
}

/**
 * A document whose files are at FILE_URL, and the answer of that address.
 *
 * @param  array<string, string>  $headers
 */
function fileAnswer(string $body = '%PDF-1.7 signed', int $status = 200, array $headers = []): MockClient
{
    return MockClient::global([
        GetDocument::class => found(['files' => ['original' => FILE_URL.'&original', 'signed' => FILE_URL]]),
        DownloadFile::class => MockResponse::make($body, $status, $headers),
    ]);
}

function documentOne(string $id = 'document-1'): RequestReference
{
    return new RequestReference('tenant', $id);
}

/** A submission of agreement() that got no answer. */
function unanswered(?string $remoteId = null, bool $completed = false): Submission
{
    return new Submission(
        '01JG00000000000000000000AA',
        'tenant',
        'Service agreement 2030-017',
        [hash('sha256', '%PDF-1.7 contract')],
        new DateTimeImmutable('2030-01-02T03:00:00Z'),
        $remoteId,
        $completed ? 'create' : null,
        $completed,
    );
}

/**
 * A listed document that matches agreement().
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function listedDocument(array $overrides = []): array
{
    return $overrides + [
        'id' => 'document-1',
        'name' => 'Service agreement 2030-017',
        'created_at' => '2030-01-02T03:00:01.000000Z',
        'signatures' => [
            Payloads::signature(['public_id' => 'owner', 'email' => 'owner@example.com', 'action' => null]),
            Payloads::signature(['email' => 'Ann@Example.com']),
        ],
    ];
}

/** @return array{query: string, variables: array<string, mixed>} the JSON sent by a query */
function sentQuery(PendingRequest $pending): array
{
    $body = $pending->body();
    expect($body)->toBeInstanceOf(JsonBodyRepository::class);
    /** @var array{query: string, variables: array<string, mixed>} $sent */
    $sent = $body?->all();

    return $sent;
}

test('find asks for the document by its id and maps it', function (): void {
    $mock = MockClient::global([GetDocument::class => found()]);

    $remote = autentique()->find(new RequestReference('another', 'document-1'));

    expect($remote->reference->connection)->toBe('tenant')
        ->and($remote->reference->id)->toBe('document-1')
        ->and($remote->title)->toBe('Service agreement 2030-017')
        ->and($remote->status)->toBe(Status::Pending)
        ->and($remote->signerCount)->toBe(2);
    $mock->assertSent(function (GetDocument $request, Response $response): bool {
        $pending = $response->getPendingRequest();
        $body = sentQuery($pending);

        expect($body['variables'])->toBe(['id' => 'document-1'])
            ->and($body['query'])->toContain('document(id: $id)', 'signed_count', 'files { original signed }')
            ->and($pending->getUrl())->toBe('https://api.autentique.com.br/v2/graphql')
            ->and($pending->headers()->get('Authorization'))->toBe('Bearer '.TOKEN)
            ->and($pending->config()->get('allow_redirects'))->toBeFalse();

        return true;
    });
});

test('a document the provider does not know is not found', function (array $body): void {
    /** @var array<string, mixed> $body */
    MockClient::global([GetDocument::class => MockResponse::make($body)]);

    $exception = failure(fn () => autentique()->find(documentOne()), RequestNotFound::class);

    expect($exception->reference->id)->toBe('document-1')
        ->and($exception->connection)->toBe('tenant');
})->with([
    'unknown or deleted' => [['errors' => [['message' => 'document_not_found']], 'data' => ['document' => null]]],
    'no document and no error' => [['data' => ['document' => null]]],
    'an id that cannot be read' => [['errors' => [['message' => 'Variable "$id" got invalid value "x"; Cannot represent']]]],
]);

test('a read that fails says why, with one call only', function (array|string $body, int $status, string $class): void {
    $mock = MockClient::global([GetDocument::class => MockResponse::make($body, $status, ['Retry-After' => '7'])]);

    $exception = failure(fn () => autentique()->find(documentOne()));

    expect($exception::class)->toBe($class)
        ->and($exception->connection)->toBe('tenant');
    $mock->assertSentCount(1);
})->with([
    'server error' => ['', 500, ProviderUnavailable::class],
    'request timeout' => ['', 408, ProviderUnavailable::class],
    'redirect' => ['', 302, ProviderUnavailable::class],
    'unreadable body' => ['<html></html>', 200, ProviderUnavailable::class],
    'no data' => [[], 200, ProviderUnavailable::class],
    'data without the document' => [['data' => []], 200, ProviderUnavailable::class],
    'document without an id' => [['data' => ['document' => ['name' => 'x']]], 200, ProviderUnavailable::class],
    'a document with errors is not trusted' => [Payloads::found() + ['errors' => [['message' => 'internal']]], 200, ProviderUnavailable::class],
    'rate limit' => [['message' => 'Too Many Attempts.'], 429, RateLimited::class],
    'unauthenticated' => ['', 401, PlanOrPermission::class],
    'bad request' => ['', 400, ProviderRejected::class],
]);

test('the seconds to wait for a read are reported', function (): void {
    MockClient::global([GetDocument::class => MockResponse::make('', 429, ['Retry-After' => '7'])]);

    expect(failure(fn () => autentique()->find(documentOne()), RateLimited::class)->retryAfter)->toBe(7);
});

test('a failure of the client in a read leaves as unavailable', function (): void {
    MockClient::global([GetDocument::class => MockResponse::make()->throw(
        fn (PendingRequest $pending) => new FatalRequestException(new Exception('timeout '.TOKEN), $pending),
    )]);

    failure(fn () => autentique()->find(documentOne()), ProviderUnavailable::class);
});

test('a read without a mock does not leave the machine', function (): void {
    expect(fn () => autentique()->find(documentOne()))->toThrow(StrayRequestException::class);
});

test('download fetches the file at the address of the API, without the token', function (Artifact $artifact, string $url): void {
    $mock = fileAnswer('%PDF-1.7 '.$artifact->value);

    expect(autentique()->download(documentOne(), $artifact))->toBe('%PDF-1.7 '.$artifact->value);

    $mock->assertSent(function (mixed $request, Response $response) use ($url): bool {
        if (! $request instanceof DownloadFile) {
            return false;
        }

        $pending = $response->getPendingRequest();

        expect((string) $pending->createPsrRequest()->getUri())->toBe($url)
            ->and($pending->headers()->get('Authorization'))->toBeNull()
            ->and($pending->getMethod()->value)->toBe('GET')
            ->and($pending->config()->get('allow_redirects'))->toBeFalse()
            ->and($pending->config()->get('timeout'))->toBe(60.0)
            ->and($pending->config()->get('connect_timeout'))->toBe(10.0);

        return true;
    });
})->with([
    [Artifact::Original, FILE_URL.'&original'],
    [Artifact::Signed, FILE_URL],
]);

test('a connection without a configured download limit defaults to 20 MiB', function (): void {
    fileAnswer('%PDF-', 200, ['Content-Length' => '20971521']);
    $driver = new AutentiqueDriver('custom', ['token' => TOKEN]);
    $exception = failure(fn () => $driver->download(documentOne(), Artifact::Original), DownloadTooLarge::class);

    expect($exception->maxBytes)->toBe(20 * 1024 * 1024);
});

test('the download limit includes the last byte and is independent of the upload limit', function (bool $declared): void {
    $pdf = '%PDF-123';
    fileAnswer($pdf, 200, $declared ? ['Content-Length' => '8'] : []);

    $driver = autentique(['max_download_bytes' => '8', 'max_file_bytes' => 1]);

    expect($driver->download(documentOne(), Artifact::Original))->toBe($pdf);
})->with([true, false]);

test('one byte above the download limit raises a safe package exception', function (?string $length): void {
    fileAnswer('%PDF-1234', 200, $length === null ? [] : ['Content-Length' => $length]);

    $exception = failure(fn () => autentique(['max_download_bytes' => 8])->download(documentOne(), Artifact::Signed), DownloadTooLarge::class);

    expect($exception->maxBytes)->toBe(8)
        ->and($exception->connection)->toBe('tenant')
        ->and($exception->getMessage())->toContain('download limit of 8 bytes');
})->with(['declared' => ['9'], 'unknown' => [null], 'understated' => ['8']]);

test('the transfer stops at the headers or the first overflowing chunk and discards the partial PDF', function (bool $declared): void {
    $received = [];
    $sink = null;
    MockClient::global([
        GetDocument::class => found(['files' => ['signed' => FILE_URL]]),
        DownloadFile::class => function (PendingRequest $pending) use ($declared, &$received, &$sink): MockResponse {
            $config = $pending->config();
            $headers = $config->get('on_headers');
            $sink = $config->get('sink');
            if (! is_callable($headers) || ! $sink instanceof StreamInterface) {
                throw new LogicException('Missing transfer controls.');
            }
            $headers(new PsrResponse(103));
            $headers(new PsrResponse(200, $declared ? ['Content-Length' => '9'] : []));
            foreach (['%PDF-', '123', '4', 'unread'] as $chunk) {
                $received[] = $chunk;
                $sink->write($chunk);
            }

            return MockResponse::make();
        },
    ]);

    failure(fn () => autentique(['max_download_bytes' => 8])->download(documentOne(), Artifact::Signed), DownloadTooLarge::class);

    expect($received)->toBe($declared ? [] : ['%PDF-', '123', '4'])
        ->and($sink)->toBeInstanceOf(StreamInterface::class);
    if ($sink instanceof StreamInterface) {
        expect($sink->isReadable())->toBeFalse();
    }
})->with([true, false]);

test('an oversized error page preserves the HTTP failure', function (int $status, string $class): void {
    fileAnswer('error page', $status, ['Content-Length' => '10', 'Retry-After' => '9']);

    $exception = failure(fn () => autentique(['max_download_bytes' => 8])->download(documentOne(), Artifact::Signed));

    expect($exception::class)->toBe($class);
    if ($exception instanceof RateLimited) {
        expect($exception->retryAfter)->toBe(9);
    }
})->with([
    [404, ArtifactNotAvailable::class],
    [425, ArtifactNotAvailable::class],
    [429, RateLimited::class],
    [500, ProviderUnavailable::class],
]);

test('an invalid download limit fails before the lookup', function (mixed $value): void {
    $mock = MockClient::global([]);
    $exception = failure(fn () => autentique(['max_download_bytes' => $value])->download(documentOne(), Artifact::Original), InvalidConfiguration::class);

    expect($exception->getMessage())->toContain('max_download_bytes');
    $mock->assertNothingSent();
})->with([0, -1, 1.5, 'invalid', true, '9223372036854775808']);

test('a file that cannot be delivered says why, without its address', function (string $body, int $status, string $class): void {
    fileAnswer($body, $status, ['Retry-After' => '7', 'Location' => FILE_URL]);
    Log::spy();

    ini_set('zend.exception_ignore_args', '0');
    $exception = failure(fn () => autentique()->download(documentOne(), Artifact::Signed));

    expect($exception::class)->toBe($class)
        ->and($exception->connection)->toBe('tenant');
    // The arguments that the frames of the package keep, which an error tracker reads.
    $arguments = array_column(array_filter($exception->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'ElePHPant\\ESignature\\Drivers\\')), 'args');
    expect($arguments)->not->toBeEmpty();
    assertHidden($exception->getMessage().print_r($arguments, true), ['file-secret']);
    Log::shouldNotHaveReceived('log');
    Log::shouldNotHaveReceived('error');
})->with([
    'not ready' => ['', 425, ArtifactNotAvailable::class],
    'not there' => ['', 404, ArtifactNotAvailable::class],
    'redirect' => ['', 302, ProviderUnavailable::class],
    'server error' => ['', 500, ProviderUnavailable::class],
    'forbidden' => ['', 403, ProviderUnavailable::class],
    'partial content' => ['%PDF-1.7', 206, ProviderUnavailable::class],
    'not a PDF' => ['<html></html>', 200, ProviderUnavailable::class],
    'empty' => ['', 200, ProviderUnavailable::class],
    'rate limit' => ['', 429, RateLimited::class],
]);

test('a failure of the client in a download does not show the address', function (): void {
    MockClient::global([
        GetDocument::class => found(['files' => ['signed' => FILE_URL]]),
        DownloadFile::class => MockResponse::make()->throw(
            fn (PendingRequest $pending) => new FatalRequestException(new Exception('timeout '.FILE_URL), $pending),
        ),
    ]);

    $exception = failure(fn () => autentique()->download(documentOne(), Artifact::Signed), ProviderUnavailable::class);

    assertHidden($exception->getMessage(), ['file-secret']);
});

test('an address that is not https is never requested', function (mixed $url, string $class): void {
    $mock = MockClient::global([GetDocument::class => found(['files' => ['signed' => $url]])]);

    $exception = failure(fn () => autentique()->download(documentOne(), Artifact::Signed));

    expect($exception::class)->toBe($class);
    assertHidden($exception->getMessage(), ['file-secret']);
    $mock->assertSentCount(1);
})->with([
    'plain http' => ['http://files.example.test/file-secret', ProviderUnavailable::class],
    'another scheme' => ['file:///etc/file-secret', ProviderUnavailable::class],
    'relative' => ['/file-secret', ProviderUnavailable::class],
    'no host' => ['https:///file-secret', ProviderUnavailable::class],
    'line break' => ["https://files.example.test/file-secret\n", ProviderUnavailable::class],
    'not a text' => [['https://files.example.test/file-secret'], ProviderUnavailable::class],
    'null' => [null, ArtifactNotAvailable::class],
    'empty' => ['', ArtifactNotAvailable::class],
]);

test('a document without files has none available', function (): void {
    MockClient::global([GetDocument::class => found(['files' => null])]);

    $exception = failure(fn () => autentique()->download(documentOne(), Artifact::Original), ArtifactNotAvailable::class);

    expect($exception->artifact)->toBe(Artifact::Original);
});

test('no dump of a download request shows the address', function (): void {
    $request = new DownloadFile(FILE_URL, 1, 1);

    assertHidden(dumped($request).var_export($request, true).json_encode($request), ['file-secret']);
});

test('resume refuses another title or other contents before any call', function (SignatureRequest $other): void {
    $sent = MockClient::global();

    $exception = failure(fn () => autentique()->resume(unanswered('document-1'), $other), InvalidRequest::class);

    expect($exception->errors)->toHaveKey('request');
    $sent->assertNothingSent();
})->with([
    'title' => [fn () => new SignatureRequest('Another', agreement()->documents, agreement()->signers)],
    'contents' => [fn () => new SignatureRequest('Service agreement 2030-017', [Document::fromContents('%PDF-1.7 other', 'contract.pdf')], agreement()->signers)],
]);

test('resume validates the request first', function (): void {
    $sent = MockClient::global();

    failure(fn () => autentique()->resume(unanswered(), SignatureRequest::make('Service agreement 2030-017')), InvalidRequest::class);
    $sent->assertNothingSent();
});

test('a submission whose deadline passed is resumed with the request built without it', function (): void {
    $mock = MockClient::global([GetDocument::class => found()]);
    $expired = agreement()->expiresAt(new DateTimeImmutable('2000-01-01T00:00:00Z'));

    $exception = failure(fn () => autentique()->resume(unanswered('document-1'), $expired), InvalidRequest::class);

    expect($exception->errors)->toHaveKey('expires_at');
    $mock->assertNothingSent();

    expect(autentique()->resume(unanswered('document-1'), agreement())->completed)->toBeTrue();
    $mock->assertSentCount(1);
});

test('resume with a remote id checks it and completes the submission', function (): void {
    $mock = MockClient::global([GetDocument::class => found()]);
    $events = dispatched();

    $resumed = autentique()->resume(unanswered('document-1'), agreement());

    expect($resumed->completed)->toBeTrue()
        ->and($resumed->id)->toBe('01JG00000000000000000000AA')
        ->and($resumed->remoteId)->toBe('document-1')
        ->and($resumed->lastStep)->toBe('create')
        ->and($resumed->remote?->status)->toBe(Status::Pending)
        ->and(names($events))->toBe(['SubmissionStepCompleted'])
        ->and($events[0]?->submission->remoteId)->toBe('document-1');
    $mock->assertSentCount(1);
});

test('resume of a completed submission still asks the provider and announces nothing', function (): void {
    $mock = MockClient::global([GetDocument::class => found()]);
    $events = dispatched();
    $stored = unanswered('other', true)->withRemoteId('document-1');

    expect(autentique()->resume($stored, agreement())->remoteId)->toBe('document-1')
        ->and($events)->toHaveCount(0);
    $mock->assertSentCount(1);
});

test('resume refuses a remote id of another title', function (mixed $name): void {
    MockClient::global([GetDocument::class => found(['name' => $name])]);
    $events = dispatched();

    $exception = failure(fn () => autentique()->resume(unanswered('document-1'), agreement()), InvalidRequest::class);

    expect($exception->errors)->toHaveKey('remote_id')
        ->and($events)->toHaveCount(0);
})->with(['Another', 'Service agreement 2030-017 ', null]);

test('resume without a remote id lists the candidates and never creates or adopts', function (array $listed, array $ids): void {
    /** @var list<array<string, mixed>> $listed */
    $mock = MockClient::global([SearchDocuments::class => MockResponse::make(Payloads::listed($listed))]);
    $events = dispatched();

    $exception = failure(fn () => autentique()->resume(unanswered(), agreement()), UnknownOutcome::class);

    expect(array_column($exception->candidates, 'id'))->toBe($ids)
        ->and($exception->submission->remoteId)->toBeNull()
        ->and($exception->submission->completed)->toBeFalse()
        ->and($events)->toHaveCount(0);
    $mock->assertSentCount(1);
})->with([
    'none' => [[], []],
    'one' => [[listedDocument(), listedDocument(['id' => 'document-2', 'name' => 'Service agreement 2030-017 copy'])], ['document-1']],
    'several' => [[listedDocument(), listedDocument(['id' => 'document-2'])], ['document-1', 'document-2']],
]);

test('the search looks in the folder and in the sandbox of the request', function (bool $sandbox, ?string $folder, array $variables): void {
    /** @var array<string, mixed> $variables */
    $mock = MockClient::global([SearchDocuments::class => MockResponse::make(Payloads::listed())]);
    $request = $folder === null ? agreement() : agreement()->options(new AutentiqueOptions(folderId: $folder));

    failure(fn () => autentique(['sandbox' => $sandbox])->resume(unanswered(), $request), UnknownOutcome::class);

    $mock->assertSent(function (SearchDocuments $search, Response $response) use ($variables): bool {
        $body = sentQuery($response->getPendingRequest());

        expect($body['variables'])->toBe($variables)
            ->and($body['query'])->toContain('limit: 60, page: 1');

        return true;
    });
})->with([
    [true, null, ['name' => 'Service agreement 2030-017', 'onlySandbox' => true]],
    [false, null, ['name' => 'Service agreement 2030-017']],
    [true, 'folder-1', ['name' => 'Service agreement 2030-017', 'folderId' => 'folder-1', 'onlySandbox' => true]],
    [false, '', ['name' => 'Service agreement 2030-017']],
]);

test('a list that cannot be read is not an empty list', function (array $body): void {
    /** @var array<string, mixed> $body */
    MockClient::global([SearchDocuments::class => MockResponse::make($body)]);

    failure(fn () => autentique()->resume(unanswered(), agreement()), ProviderUnavailable::class);
})->with([
    'no list' => [['data' => ['documents' => null]]],
    'not a list' => [['data' => ['documents' => ['data' => 'x']]]],
    'error' => [['errors' => [['message' => 'document_not_found']], 'data' => ['documents' => null]]],
]);

test('the clock difference tolerated comes from the connection', function (mixed $skew, int $candidates): void {
    MockClient::global([SearchDocuments::class => MockResponse::make(Payloads::listed([
        listedDocument(['created_at' => '2030-01-02T02:55:00.000000Z']),
    ]))]);

    $exception = failure(fn () => autentique(['reconcile_skew' => $skew])->resume(unanswered(), agreement()), UnknownOutcome::class);

    expect($exception->candidates)->toHaveCount($candidates);
})->with([[null, 1], [300, 1], ['299', 0], [0, 0]]);

test('a clock difference that makes no sense is a configuration error', function (mixed $skew): void {
    $sent = MockClient::global();

    failure(fn () => autentique(['reconcile_skew' => $skew])->resume(unanswered(), agreement()), InvalidConfiguration::class);
    $sent->assertNothingSent();
})->with([-1, 'soon']);

function byPhoneAgreement(): SignatureRequest
{
    return SignatureRequest::make('Service agreement 2030-017')
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(name: 'Ann Doe', phone: '+5511900000000', channel: DeliveryChannel::WhatsApp))
        ->signer(new Signer(phone: '+5511900000001', channel: DeliveryChannel::Sms));
}

test('a signer by phone is sent with its delivery method, and comes back without email or link', function (): void {
    $mock = answer(Payloads::created(['signatures' => [
        Payloads::signature(['public_id' => 'signer-1', 'name' => 'Ann Doe', 'delivery_method' => 'DELIVERY_METHOD_WHATSAPP']),
        Payloads::signature(['public_id' => 'signer-2', 'delivery_method' => 'DELIVERY_METHOD_SMS']),
    ]]));

    $submission = autentique()->submit(byPhoneAgreement());

    $mock->assertSent(function (CreateDocument $request, Response $response): bool {
        [$operations] = sentVariables($response->getPendingRequest());

        expect($operations['variables']['signers'])->toBe([
            ['name' => 'Ann Doe', 'phone' => '+5511900000000', 'delivery_method' => 'DELIVERY_METHOD_WHATSAPP', 'action' => 'SIGN'],
            ['phone' => '+5511900000001', 'delivery_method' => 'DELIVERY_METHOD_SMS', 'action' => 'SIGN'],
        ])->and($operations['query'])->toContain('public_id name email delivery_method action');

        return true;
    });

    assert($submission->remote !== null);
    [$ann, $other] = $submission->remote->signers;

    expect([$ann->id, $ann->name, $ann->email, $ann->signingUrl])->toBe(['signer-1', 'Ann Doe', null, null])
        ->and([$other->id, $other->name, $other->email, $other->signingUrl])->toBe(['signer-2', null, null, null]);
});

test('the queries that read a document ask for the delivery method', function (string $class, Closure $call): void {
    /** @var class-string<GetDocument|SearchDocuments> $class */
    $mock = MockClient::global([
        GetDocument::class => found(),
        SearchDocuments::class => MockResponse::make(Payloads::listed()),
    ]);

    try {
        $call();
    } catch (UnknownOutcome) {
        // The answer of a resume without a remote id.
    }

    $mock->assertSent(function (GetDocument|SearchDocuments $request, Response $response) use ($class): bool {
        $body = $response->getPendingRequest()->body();
        assert($body instanceof JsonBodyRepository);

        expect($request)->toBeInstanceOf($class)
            ->and($body->all()['query'])->toContain('public_id name email delivery_method action');

        return true;
    });
})->with([
    'find' => [GetDocument::class, fn () => autentique()->find(new RequestReference('tenant', 'document-1'))],
    'search' => [SearchDocuments::class, fn () => autentique()->resume(unanswered(), agreement())],
]);

test('resume finds the document of a request by phone', function (): void {
    MockClient::global([SearchDocuments::class => MockResponse::make(Payloads::listed([
        listedDocument(['signatures' => [
            Payloads::signature(['name' => 'Ann Doe', 'delivery_method' => 'DELIVERY_METHOD_WHATSAPP', 'user' => ['name' => 'Ann Account', 'email' => 'ann@example.com']]),
            Payloads::signature(['delivery_method' => 'DELIVERY_METHOD_SMS']),
        ]]),
        listedDocument(['id' => 'document-2', 'signatures' => [
            Payloads::signature(['name' => 'Ann Doe', 'delivery_method' => 'DELIVERY_METHOD_SMS']),
            Payloads::signature(['delivery_method' => 'DELIVERY_METHOD_WHATSAPP']),
        ]]),
    ]))]);

    $exception = failure(fn () => autentique()->resume(unanswered(), byPhoneAgreement()), UnknownOutcome::class);

    expect(array_column($exception->candidates, 'id'))->toBe(['document-1']);
});

test('an empty download limit, as in an empty .env line, means the default', function (): void {
    fileAnswer('%PDF-123', 200, []);

    expect(autentique(['max_download_bytes' => ''])->download(documentOne(), Artifact::Original))->toBe('%PDF-123');
});
