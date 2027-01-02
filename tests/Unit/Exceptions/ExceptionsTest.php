<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\DownloadTooLarge;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use ElePHPant\ESignature\Exceptions\PartialSubmission;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;

test('an exception carries its public data and nothing chained', function (ESignatureException $exception, array $data): void {
    expect($exception)->toBeInstanceOf(RuntimeException::class)
        ->and($exception->getMessage())->toBe('Message')
        ->and($exception->getPrevious())->toBeNull()
        ->and($exception->connection)->toBe('autentique')
        ->and(array_diff_key(get_object_vars($exception), ['connection' => true]))->toEqual($data);
})->with([
    'configuration' => [fn () => new InvalidConfiguration('Message', 'autentique'), []],
    'request' => [fn () => new InvalidRequest('Message', ['title' => ['Empty.']], 'autentique'), ['errors' => ['title' => ['Empty.']]]],
    'feature' => [fn () => new UnsupportedFeature('Message', 'sms', 'autentique'), ['feature' => 'sms']],
    'rejected' => [fn () => new ProviderRejected('Message', 422, ['code'], 'autentique'), ['httpStatus' => 422, 'codes' => ['code']]],
    'plan' => [fn () => new PlanOrPermission('Message', ['unauthorized'], 'autentique'), ['codes' => ['unauthorized']]],
    'rate' => [fn () => new RateLimited('Message', 30, 'autentique'), ['retryAfter' => 30]],
    'unknown outcome' => [
        fn () => new UnknownOutcome('Message', submission(), [new RequestReference('autentique', 'a')]),
        fn () => ['submission' => submission(), 'candidates' => [new RequestReference('autentique', 'a')]],
    ],
    'partial' => [
        fn () => new PartialSubmission('Message', submission(), 'rate_limited', 60),
        fn () => ['submission' => submission(), 'candidates' => [], 'reason' => 'rate_limited', 'retryAfter' => 60],
    ],
    'unavailable' => [fn () => new ProviderUnavailable('Message', 503, 'autentique'), ['httpStatus' => 503]],
    'not found' => [
        fn () => new RequestNotFound('Message', new RequestReference('autentique', 'a')),
        ['reference' => new RequestReference('autentique', 'a')],
    ],
    'artifact' => [fn () => new ArtifactNotAvailable('Message', Artifact::Signed, 'autentique'), ['artifact' => Artifact::Signed]],
    'download' => [fn () => new DownloadTooLarge('Message', 100, 'autentique'), ['maxBytes' => 100]],
    'webhook' => [fn () => new InvalidWebhook('Message', 'autentique'), []],
]);

test('an explicit connection wins over the one of the data', function (): void {
    expect((new UnknownOutcome('Message', submission(), connection: 'other'))->connection)->toBe('other')
        ->and((new UnknownOutcome('Message', submission()))->candidates)->toBe([])
        ->and((new RequestNotFound('Message', new RequestReference('a', 'b'), 'other'))->connection)->toBe('other');
});

test('each exception declares its own constructor', function (): void {
    $files = glob(dirname(__DIR__, 3).'/src/Exceptions/*.php') ?: [];

    expect($files)->toHaveCount(14);

    foreach ($files as $file) {
        /** @var class-string $class */
        $class = 'ElePHPant\ESignature\Exceptions\\'.basename($file, '.php');
        $reflection = new ReflectionClass($class);

        expect($reflection->getConstructor()?->getDeclaringClass()->getName())->toBe($class)
            ->and($reflection->isAbstract() || $reflection->isSubclassOf(ESignatureException::class))->toBeTrue();
    }
});

test('a partial submission is an unknown outcome, with nothing chained and no candidate', function (): void {
    $exception = new PartialSubmission('Message', submission('remote-1', 'upload'));

    expect($exception)->toBeInstanceOf(UnknownOutcome::class)
        ->and($exception->getPrevious())->toBeNull()
        ->and($exception->candidates)->toBe([])
        ->and($exception->reason)->toBeNull()
        ->and($exception->retryAfter)->toBeNull()
        ->and($exception->connection)->toBe('autentique')
        ->and((new PartialSubmission('Message', submission(), connection: 'other'))->connection)->toBe('other');
});

test('a dump of a partial submission shows no personal data and no address of the submission', function (): void {
    // The frames of the test runner hold the names of every data set, addresses included.
    $ignoreArgs = ini_set('zend.exception_ignore_args', '1');
    $exception = new PartialSubmission('Message', submission('remote-1', 'upload', true, remoteRequest()), 'unknown');
    ini_set('zend.exception_ignore_args', (string) $ignoreArgs);

    $dump = dumped($exception).$exception;

    expect($dump)->toContain('01JG00000000000000000000AA');
    assertHidden($dump, ['example.test', 'example.com', 'Ann Doe']);
});
