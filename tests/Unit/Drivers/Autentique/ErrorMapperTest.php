<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Drivers\Autentique\ErrorMapper;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Payloads;

function refusal(int $status, mixed $body = null, mixed $retryAfter = null): ?ESignatureException
{
    return (new ErrorMapper('autentique'))->refusal($status, $body, $retryAfter);
}

/**
 * @template T of ESignatureException
 *
 * @param  class-string<T>  $class
 * @return T
 */
function refused(string $class, int $status, mixed $body = null, mixed $retryAfter = null): ESignatureException
{
    $exception = refusal($status, $body, $retryAfter);
    expect($exception)->toBeInstanceOf($class);

    /** @var T $exception */
    return $exception;
}

test('an answer that proves nothing is not a refusal', function (int $status, mixed $body): void {
    expect(refusal($status, $body))->toBeNull();
})->with([
    'server error' => [500, null],
    'request timeout' => [408, null],
    'client closed request' => [499, null],
    'request timeout with a validation body' => [408, Payloads::invalid(['file' => ['required']])],
    'server error with a validation body' => [502, Payloads::invalid(['file' => ['required']])],
    'redirect' => [302, null],
    'redirect with errors' => [300, ['errors' => [['message' => 'unauthorized']]]],
    'informational' => [199, ['errors' => [['message' => 'unauthorized']]]],
    'unreadable body' => [200, null],
    'text body' => [200, 'oops'],
    'empty object' => [200, []],
    'no errors and no data' => [200, ['data' => ['createDocument' => null]]],
    'unknown error with data' => [200, ['errors' => [['message' => 'internal']], 'data' => null]],
    'errors that are not a list' => [200, ['errors' => 'boom']],
]);

test('a 429 is a rate limit, with the seconds when they are given', function (mixed $header, ?int $seconds): void {
    $exception = refused(RateLimited::class, 429, ['message' => 'Too Many Attempts.'], $header);

    expect($exception->retryAfter)->toBe($seconds)
        ->and($exception->connection)->toBe('autentique');
})->with([['21', 21], [null, null], ['soon', null], [['1', '2'], null]]);

test('401 and 403 are about the account', function (int $status): void {
    $exception = refused(PlanOrPermission::class, $status, ['errors' => [['message' => 'unauthorized']]]);

    expect($exception->codes)->toBe(['unauthorized'])
        ->and($exception->connection)->toBe('autentique');
})->with([401, 403]);

test('another 4xx is a rejection', function (int $status): void {
    $exception = refused(ProviderRejected::class, $status);

    expect($exception->httpStatus)->toBe($status)
        ->and($exception->codes)->toBe([])
        ->and($exception->connection)->toBe('autentique');
})->with([400, 404, 409, 422, 498]);

test('the validation category gives the errors by field', function (): void {
    $exception = refused(InvalidRequest::class, 200, Payloads::invalid([
        'file' => ['must_not_be_greater_than_kilobytes:5120'],
        'signers.1.email' => ['format_is_invalid'],
    ]));

    expect($exception->errors)->toBe([
        'file' => ['must_not_be_greater_than_kilobytes:5120'],
        'signers.1.email' => ['format_is_invalid'],
    ])
        ->and($exception->connection)->toBe('autentique');
});

test('a validation text that is not a code is not copied', function (): void {
    $exception = refused(InvalidRequest::class, 200, Payloads::invalid(['ann@example.com' => ['ann@example.com is taken']]));
    $mixed = refused(InvalidRequest::class, 200, ['errors' => ['text', ['extensions' => ['category' => 'validation', 'validation' => [0 => 'required', 'a' => [['x']], 'b' => [5]]]]]]);
    $none = refused(InvalidRequest::class, 200, ['errors' => [['extensions' => ['category' => 'validation']]]]);
    $long = str_repeat('a', 101);

    expect($exception->errors)->toBe(['invalid' => ['invalid']])
        ->and($mixed->errors)->toBe([0 => ['required'], 'a' => ['invalid'], 'b' => ['5']])
        ->and($none->errors)->toBe([])
        ->and(refused(InvalidRequest::class, 200, Payloads::invalid([str_repeat('a', 100) => [$long]]))->errors)->toBe([str_repeat('a', 100) => ['invalid']]);
});

test('the messages about credits and permission are about the account', function (string $message): void {
    $exception = refused(PlanOrPermission::class, 200, ['errors' => [['message' => $message]], 'data' => null]);

    expect($exception->codes)->toBe([$message]);
})->with(['unavailable_credits', 'unavailable_verifications_credits', 'unauthorized']);

test('errors without data are a rejection, and only codes are kept', function (): void {
    $exception = refused(ProviderRejected::class, 200, ['errors' => [
        ['message' => 'Variable "$signers" got invalid value "ann@example.com".'],
        ['message' => 'some_code'],
        ['message' => str_repeat('a', 65)],
        ['other' => 'x'],
        'text',
    ]]);

    expect($exception->httpStatus)->toBe(200)
        ->and($exception->codes)->toBe(['some_code'])
        ->and($exception->getMessage())->not->toContain('ann@example.com');
});

test('a code followed by a line break is not a code', function (): void {
    $rejected = refused(ProviderRejected::class, 200, ['errors' => [['message' => "some_code\n"]]]);
    $invalid = refused(InvalidRequest::class, 200, Payloads::invalid(["file\n" => ["required\n"]]));

    expect($rejected->codes)->toBe([])->and($invalid->errors)->toBe(['invalid' => ['invalid']]);
});

test('a failed query is explained', function (int $status, mixed $body, bool $byId, string $class): void {
    $reference = $byId ? new RequestReference('autentique', 'document-1') : null;
    /** @var class-string<ESignatureException> $class */
    expect((new ErrorMapper('autentique'))->unread($status, $body, null, $reference))->toBeInstanceOf($class);
})->with([
    [429, null, true, RateLimited::class],
    [401, null, true, PlanOrPermission::class],
    [403, null, true, PlanOrPermission::class],
    [400, null, true, ProviderRejected::class],
    [404, null, true, ProviderRejected::class],
    [499, null, true, ProviderUnavailable::class],
    [408, null, true, ProviderUnavailable::class],
    [500, ['errors' => [['message' => 'document_not_found']]], true, ProviderUnavailable::class],
    [199, null, true, ProviderUnavailable::class],
    [300, ['errors' => [['message' => 'document_not_found']]], true, ProviderUnavailable::class],
    [200, ['errors' => ['text', ['message' => 'document_not_found']]], true, RequestNotFound::class],
    [200, ['errors' => [['message' => 'document_not_found']], 'data' => null], false, ProviderUnavailable::class],
    [200, ['errors' => [['message' => 'Variable "$id" got invalid value']]], true, RequestNotFound::class],
    [200, ['errors' => [['message' => 'Variable "$id" got invalid value']]], false, ProviderRejected::class],
    [200, ['errors' => [['message' => 'Variable "$name" got invalid value']]], true, ProviderRejected::class],
    [200, ['errors' => [['message' => 'unauthorized']], 'data' => null], true, PlanOrPermission::class],
    [200, ['errors' => [['message' => 'internal']], 'data' => null], true, ProviderUnavailable::class],
    [200, ['data' => null], true, ProviderUnavailable::class],
    [200, null, true, ProviderUnavailable::class],
]);
