<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueConnector;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Payloads;
use Illuminate\Support\Facades\Event;
use Saloon\Data\MultipartValue;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\Response;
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

test('resume, find and download are not supported yet', function (string $feature, Closure $call): void {
    $sent = MockClient::global();

    $exception = failure(fn () => $call(autentique()), UnsupportedFeature::class);

    expect($exception->feature)->toBe($feature)
        ->and($exception->connection)->toBe('tenant');
    $sent->assertNothingSent();
})->with([
    ['resume', fn (Driver $driver) => $driver->resume(submission(), agreement())],
    ['find', fn (Driver $driver) => $driver->find(new RequestReference('tenant', 'document-1'))],
    ['download', fn (Driver $driver) => $driver->download(new RequestReference('tenant', 'document-1'), Artifact::Signed)],
]);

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
