<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Drivers\D4Sign\ErrorMapper;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;

function d4unread(int $status, mixed $body = null): ESignatureException
{
    return (new ErrorMapper('d4sign'))->unread($status, $body, new RequestReference('d4sign', 'abc'));
}

test('a quota or a 429 is a rate limit without a time to retry', function (int $status, mixed $body): void {
    $exception = d4unread($status, $body);
    assert($exception instanceof RateLimited);

    expect($exception->retryAfter)->toBeNull()
        ->and($exception->connection)->toBe('d4sign');
})->with([
    [401, ['status' => false, 'error' => 'Voce atingiu o TEMPO LIMITE para este metodo']],
    [429, null],
]);

test('another 401 or a 403 is about the account', function (int $status, mixed $body): void {
    $exception = d4unread($status, $body);
    assert($exception instanceof PlanOrPermission);

    expect($exception->codes)->toBe([])
        ->and($exception->connection)->toBe('d4sign');
})->with([
    [401, ['message' => 'API error: Check API user.']],
    [401, null],
    [403, ['error' => 'tempo limite']],
]);

test('File not founded is an unknown request, in any of the three shapes', function (string $field): void {
    $exception = d4unread(400, [$field => 'File not founded']);
    assert($exception instanceof RequestNotFound);

    expect($exception->reference->id)->toBe('abc')
        ->and($exception->connection)->toBe('d4sign');
})->with(['message', 'Error', 'error']);

test('another 4xx is a rejection', function (int $status): void {
    $exception = d4unread($status, ['message' => 'File already canceled']);
    assert($exception instanceof ProviderRejected);

    expect($exception->httpStatus)->toBe($status)
        ->and($exception->codes)->toBe([])
        ->and($exception->connection)->toBe('d4sign');
})->with([400, 404, 422, 498]);

test('anything else is an unavailable provider', function (int $status): void {
    $exception = d4unread($status, ['message' => 'File not founded']);
    assert($exception instanceof ProviderUnavailable);

    expect($exception->httpStatus)->toBe($status)
        ->and($exception->connection)->toBe('d4sign');
})->with([200, 302, 399, 408, 499, 500, 503]);
