<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\ESignatureManager;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;
use Illuminate\Contracts\Foundation\Application;

beforeEach(function (): void {
    config()->set('esignature.default', 'main');
    config()->set('esignature.connections', [
        'main' => ['driver' => 'fixture', 'token' => 'main-token'],
        'other' => ['driver' => 'fixture', 'token' => 'other-token'],
    ]);

    ESignature::extend('fixture', static function (Application $app, array $config, string $name): Driver {
        /** @var array<string, mixed> $config */
        return new FixtureDriver($name, $config);
    });
});

/** The driver of a connection, which in these tests is always the one of the fixtures. */
function fixtureDriver(Driver $driver): FixtureDriver
{
    assert($driver instanceof FixtureDriver);

    return $driver;
}

function configurationError(Closure $call): InvalidConfiguration
{
    try {
        $call();
    } catch (InvalidConfiguration $exception) {
        return $exception;
    }

    throw new RuntimeException('No InvalidConfiguration was thrown.');
}

test('a connection is made with its configuration and name', function (): void {
    $driver = fixtureDriver(ESignature::connection('other'));

    expect($driver->connection())->toBe('other')
        ->and($driver->config)->toBe(['driver' => 'fixture', 'token' => 'other-token']);
});

test('a connection is kept by name, and no name is the default one', function (): void {
    $main = ESignature::connection('main');

    expect(ESignature::connection('main'))->toBe($main)
        ->and(ESignature::connection())->toBe($main)
        ->and(ESignature::connection('other'))->not->toBe($main);
});

test('a built driver is never kept, and takes no part in the named ones', function (): void {
    $config = ['driver' => 'fixture', 'token' => 'tenant-token'];
    $first = ESignature::build($config, 'tenant');

    expect(ESignature::build($config, 'tenant'))->not->toBe($first)
        ->and(fixtureDriver(ESignature::connection('main'))->config['token'])->toBe('main-token');
});

test('a built connection cannot take the name of a configured one', function (string $name): void {
    config()->set('esignature.connections.on-demand', ['driver' => 'fixture']);
    config()->set('esignature.connections.broken', 'not an array');

    $error = configurationError(fn () => ESignature::build(['driver' => 'fixture', 'token' => 'tenant-token'], $name));

    expect($error->getMessage())->toBe("The name \"{$name}\" belongs to a configured connection.")
        ->and($error->connection)->toBe($name);
})->with(['main', 'other', 'broken', 'on-demand']);

test('the default name of build() is refused too when a connection is configured with it', function (): void {
    config()->set('esignature.connections.on-demand', ['driver' => 'fixture']);

    expect(configurationError(fn () => ESignature::build(['driver' => 'fixture']))->connection)->toBe('on-demand');
});

test('a dot in the name of build() does not reach inside a connection', function (): void {
    expect(ESignature::build(['driver' => 'fixture'], 'main.token')->connection())->toBe('main.token');
});

test('two built drivers with other tokens do not mix', function (): void {
    $one = fixtureDriver(ESignature::build(['driver' => 'fixture', 'token' => 'tenant-one']));
    $two = fixtureDriver(ESignature::build(['driver' => 'fixture', 'token' => 'tenant-two']));

    expect($one->config['token'])->toBe('tenant-one')
        ->and($two->config['token'])->toBe('tenant-two')
        ->and($one->connection())->toBe('on-demand')
        ->and(config('esignature.connections'))->toHaveCount(2);
});

test('the factory of extend() gets the application, and extend() returns the manager', function (): void {
    $given = null;
    $manager = app(ESignatureManager::class);

    $returned = $manager->extend('external', function (Application $app, array $config, string $name) use (&$given): Driver {
        $given = $app;

        /** @var array<string, mixed> $config */
        return new FixtureDriver($name, $config);
    });
    $manager->build(['driver' => 'external']);

    expect($returned)->toBe($manager)->and($given)->toBe(app());
});

test('validate and submit use the default connection', function (): void {
    $request = SignatureRequest::make('Contract');

    ESignature::validate($request);
    $submission = ESignature::submit($request);

    expect($submission->connection)->toBe('main')
        ->and(array_column(fixtureDriver(ESignature::connection('main'))->calls, 0))->toBe(['validate', 'submit'])
        ->and(fixtureDriver(ESignature::connection('other'))->calls)->toBe([]);
});

test('resume, find and download use the connection of what they are given', function (): void {
    $request = SignatureRequest::make('Contract');
    $submission = fixtureDriver(ESignature::connection('other'))->submit($request);
    $reference = new RequestReference('other', 'remote-1');

    expect(ESignature::resume($submission, $request))->toBe($submission)
        ->and(ESignature::find($reference)->reference)->toBe($reference)
        ->and(ESignature::download($reference, Artifact::Signed))->toBe('%PDF- signed from other')
        ->and(array_column(fixtureDriver(ESignature::connection('other'))->calls, 0))->toBe(['submit', 'resume', 'find', 'download'])
        ->and(fixtureDriver(ESignature::connection('main'))->calls)->toBe([]);
});

test('a connection that is not configured is refused', function (string $name): void {
    $error = configurationError(fn () => ESignature::connection($name));

    expect($error->getMessage())->toBe("The connection \"{$name}\" is not configured.")
        ->and($error->connection)->toBe($name);
})->with(['missing', 'main.token']);

test('a configuration that cannot make a driver is refused without showing its values', function (mixed $config, string $message): void {
    config()->set('esignature.connections.broken', $config);

    $error = configurationError(fn () => ESignature::connection('broken'));

    expect($error->getMessage())->toBe($message)
        ->and($error->connection)->toBe('broken');
})->with([
    'not an array' => ['secret-value', 'The connection "broken" is not configured.'],
    'no driver' => [['token' => 'secret-value'], 'The connection "broken" has no "driver".'],
    'empty driver' => [['driver' => '', 'token' => 'secret-value'], 'The connection "broken" has no "driver".'],
    'driver of another type' => [['driver' => ['secret-value']], 'The connection "broken" has no "driver".'],
    'unknown driver' => [['driver' => 'secret-value'], 'The driver of the connection "broken" is not registered.'],
]);

test('an error of the default connection does not show the name the configuration gives it', function (): void {
    config()->set('esignature.default', 'secret-value');

    $error = configurationError(fn () => ESignature::connection());

    expect($error->getMessage())->toBe('The default connection is not configured.')
        ->and($error->connection)->toBeNull();
});

test('a default that is not a name is refused', function (mixed $default): void {
    config()->set('esignature.default', $default);

    $error = configurationError(fn () => ESignature::connection());

    expect($error->getMessage())->toBe('Set "esignature.default" to the name of a connection.');
})->with([null, '', 5]);

test('connections that are not a list of connections are refused', function (): void {
    config()->set('esignature.connections', 'secret-value');

    expect(configurationError(fn () => ESignature::connection('main'))->getMessage())
        ->toBe('The connection "main" is not configured.');
});

test('a built configuration does not reach the trace of an error', function (): void {
    $before = ini_set('zend.exception_ignore_args', '0');

    try {
        $error = configurationError(fn () => ESignature::build(['driver' => 'unknown', 'token' => 'tenant-secret']));
    } finally {
        ini_set('zend.exception_ignore_args', (string) $before);
    }

    // Only the frames of the package: the ones of the test hold what the test wrote.
    $frames = array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === ESignatureManager::class);

    expect($frames)->not->toBeEmpty()
        ->and(print_r($frames, true))->not->toContain('tenant-secret');
});
