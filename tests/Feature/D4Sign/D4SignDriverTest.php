<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\Capabilities\CancelsRequests;
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignConnector;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignDriver;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\GetDocument;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\D4Sign\Payloads;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

const D4_TOKEN = 'live_synthetic-token-api';
const D4_CRYPT = 'live_synthetic-crypt-key';
const D4_ID = '00000000-0000-4000-8000-000000000001';

beforeEach(function (): void {
    config()->set('esignature.connections.d4sign.token_api', D4_TOKEN);
    config()->set('esignature.connections.d4sign.crypt_key', D4_CRYPT);
    config()->set('esignature.connections.d4sign.sandbox', true);
    config()->set('esignature.connections.d4sign.safe', '00000000-0000-4000-8000-0000000000aa');
});

/** @param array<string, mixed> $config */
function d4sign(array $config = []): Driver
{
    return ESignature::build($config + (array) config('esignature.connections.d4sign'), 'tenant');
}

/** @param array<mixed>|string $body */
function d4answer(array|string $body, int $status = 200): MockClient
{
    return MockClient::global([GetDocument::class => MockResponse::make($body, $status)]);
}

/**
 * @template T of ESignatureException
 *
 * @param  class-string<T>  $class
 * @return T
 */
function d4failure(Closure $call, string $class): ESignatureException
{
    try {
        $call();
    } catch (ESignatureException $exception) {
        expect($exception)->toBeInstanceOf($class)
            ->and($exception->getPrevious())->toBeNull();
        assertHidden($exception->getMessage().$exception, [D4_TOKEN, D4_CRYPT]);

        /** @var T $exception */
        return $exception;
    }

    throw new RuntimeException('No exception of the package was thrown.');
}

test('the default connection is still autentique, and d4sign is a driver of the package', function (): void {
    expect(config('esignature.default'))->toBe('autentique')
        ->and(d4sign()->connection())->toBe('tenant');

    $driver = ESignature::connection('d4sign');

    expect($driver instanceof D4SignDriver)->toBeTrue()
        ->and($driver instanceof CancelsRequests)->toBeFalse()
        ->and($driver instanceof ReceivesWebhooks)->toBeFalse();
});

test('find reads the list of the document once, with both keys in the query', function (mixed $sandbox, string $host): void {
    $mock = d4answer([Payloads::document()]);

    $remote = d4sign(['sandbox' => $sandbox])->find(new RequestReference('other', D4_ID));

    expect($remote->reference)->toEqual(new RequestReference('tenant', D4_ID))
        ->and($remote->status)->toBe(Status::Pending)
        ->and($remote->title)->toBe('Service agreement 2030-017');
    $mock->assertSentCount(1);
    $pending = $mock->getLastPendingRequest();
    assert($pending instanceof PendingRequest);
    $uri = $pending->createPsrRequest()->getUri();
    parse_str($uri->getQuery(), $query);

    expect($uri->getScheme().'://'.$uri->getHost().$uri->getPath())->toBe("{$host}/api/v1/documents/".D4_ID.'/list')
        ->and($query)->toBe(['tokenAPI' => D4_TOKEN, 'cryptKey' => D4_CRYPT])
        ->and($pending->config()->get('allow_redirects'))->toBeFalse()
        ->and($pending->config()->get('timeout'))->toBe(60.0)
        ->and($pending->config()->get('connect_timeout'))->toBe(10.0);
})->with([
    'sandbox' => [true, 'https://sandbox.d4sign.com.br'],
    'production' => ['false', 'https://secure.d4sign.com.br'],
]);

test('without a crypt key only the token is sent', function (mixed $cryptKey): void {
    $mock = d4answer([Payloads::document()]);

    d4sign(['crypt_key' => $cryptKey])->find(new RequestReference('tenant', D4_ID));

    $pending = $mock->getLastPendingRequest();
    assert($pending instanceof PendingRequest);
    expect($pending->query()->all())->toBe(['tokenAPI' => D4_TOKEN]);
})->with([null, '']);

test('a setting that is missing or invalid stops the request without showing a value', function (array $config, string $key): void {
    $mock = d4answer([Payloads::document()]);

    /** @var array<string, mixed> $config */
    $exception = d4failure(fn () => d4sign($config)->find(new RequestReference('tenant', D4_ID)), InvalidConfiguration::class);

    expect($exception->getMessage())->toContain("\"{$key}\"");
    assertHidden($exception->getMessage(), ['secret-value']);
    $mock->assertNothingSent();
})->with([
    'no sandbox' => [['sandbox' => null], 'sandbox'],
    'blank sandbox' => [['sandbox' => ' '], 'sandbox'],
    'unreadable sandbox' => [['sandbox' => 'secret-value'], 'sandbox'],
    'no safe' => [['safe' => null], 'safe'],
    'safe with a slash' => [['safe' => 'secret-value/x'], 'safe'],
    'no token' => [['token_api' => null], 'token_api'],
    'token with a line break' => [['token_api' => "secret-value\n"], 'token_api'],
    'crypt key with a space' => [['crypt_key' => 'secret-value x'], 'crypt_key'],
    'timeout' => [['timeout' => 0], 'timeout'],
    'connect timeout' => [['connect_timeout' => 'secret-value'], 'connect_timeout'],
    'webhook url with a query' => [['webhook' => ['url' => 'https://example.test/hook?secret-value']], 'webhook.url'],
    'webhook url with a fragment' => [['webhook' => ['url' => 'https://example.test/hook#secret-value']], 'webhook.url'],
    'webhook url that is not a text' => [['webhook' => ['url' => ['secret-value']]], 'webhook.url'],
]);

test('a webhook url without a query or a fragment is accepted', function (mixed $webhook): void {
    d4answer([Payloads::document()]);

    expect(d4sign(['webhook' => $webhook])->find(new RequestReference('tenant', D4_ID))->status)->toBe(Status::Pending);
})->with([[null], [['url' => '']], [['url' => 'https://example.test/hook']]]);

test('an id with other characters is unknown without any call', function (string $id): void {
    $mock = d4answer([Payloads::document()]);

    $exception = d4failure(fn () => d4sign()->find(new RequestReference('tenant', $id)), RequestNotFound::class);

    expect($exception->reference->id)->toBe($id);
    $mock->assertNothingSent();
})->with(['', 'a/b', '../safes', 'abc?x=1', 'abc#x', 'abc%2F', "abc\n", 'a b']);

test('a failed answer becomes an exception of the package', function (int $status, array|string $body, string $class): void {
    d4answer($body, $status);

    /** @var class-string<ESignatureException> $class */
    $exception = d4failure(fn () => d4sign()->find(new RequestReference('tenant', D4_ID)), $class);

    expect($exception->connection)->toBe('tenant');
    assertHidden($exception->getMessage(), ['provider-text']);
})->with([
    'unknown id' => [400, ['message' => 'File not founded'], RequestNotFound::class],
    'quota' => [401, ['status' => false, 'error' => 'provider-text atingiu o tempo limite'], RateLimited::class],
    'too many requests' => [429, '', RateLimited::class],
    'bad key' => [401, ['message' => 'provider-text', 'mensagem_pt' => 'provider-text'], PlanOrPermission::class],
    'forbidden' => [403, ['Error' => 'provider-text'], PlanOrPermission::class],
    'refused' => [400, ['Error' => 'provider-text'], ProviderRejected::class],
    'server error' => [500, ['message' => 'provider-text'], ProviderUnavailable::class],
    'redirect' => [302, '', ProviderUnavailable::class],
    'empty' => [200, '', ProviderUnavailable::class],
    'unreadable' => [200, 'provider-text', ProviderUnavailable::class],
    'empty list' => [200, [], ProviderUnavailable::class],
    'no id' => [200, [['uuidDoc' => '']], ProviderUnavailable::class],
    'not a document' => [200, ['text'], ProviderUnavailable::class],
    'error with success' => [200, ['message' => 'File not founded'], ProviderUnavailable::class],
    'error status with a document' => [500, [['uuidDoc' => 'abc']], ProviderUnavailable::class],
]);

test('a network failure shows neither key', function (): void {
    $address = 'https://sandbox.d4sign.com.br/api/v1?tokenAPI='.D4_TOKEN.'&cryptKey='.D4_CRYPT;
    MockClient::global([GetDocument::class => MockResponse::make()->throw(
        fn (PendingRequest $pending) => new FatalRequestException(new RuntimeException($address), $pending),
    )]);

    $exception = d4failure(fn () => d4sign()->find(new RequestReference('tenant', D4_ID)), ProviderUnavailable::class);

    expect($exception->getMessage())->toBe('D4Sign did not answer.');
});

test('no request is sent outside a mock', function (): void {
    d4sign()->find(new RequestReference('tenant', D4_ID));
})->throws(StrayRequestException::class);

test('neither key shows in a dump or a serialization', function (): void {
    d4answer([Payloads::document()]);
    $driver = d4sign();
    $driver->find(new RequestReference('tenant', D4_ID));
    $connector = new D4SignConnector(
        'https://sandbox.d4sign.com.br/api/v1',
        new SensitiveParameterValue(D4_TOKEN),
        new SensitiveParameterValue(D4_CRYPT),
        1.0,
        1.0,
    );
    $connector->createPendingRequest(new GetDocument(D4_ID));

    foreach ([$driver, $connector] as $value) {
        $cloned = (string) (new CliDumper)->dump((new VarCloner)->cloneVar($value)->withMaxDepth(20), true);

        assertHidden(dumped($value).$cloned, [D4_TOKEN, D4_CRYPT]);
        expect(dumped($value))->toContain('********')
            ->and(fn () => serialize($value))->toThrow(Exception::class);
    }
});

test('what is not implemented yet raises UnsupportedFeature without any call', function (string $operation, Closure $call): void {
    $mock = d4answer([Payloads::document()]);

    $exception = d4failure(fn () => $call(d4sign()), UnsupportedFeature::class);

    expect($exception->feature)->toBe($operation)
        ->and($exception->connection)->toBe('tenant');
    $mock->assertNothingSent();
})->with([
    ['validate', fn (Driver $driver) => $driver->validate(SignatureRequest::make('Contract'))],
    ['submit', fn (Driver $driver) => $driver->submit(SignatureRequest::make('Contract'))],
    ['resume', fn (Driver $driver) => $driver->resume(submission(), SignatureRequest::make('Contract'))],
    ['download', fn (Driver $driver) => $driver->download(new RequestReference('tenant', D4_ID), Artifact::Signed)],
]);
