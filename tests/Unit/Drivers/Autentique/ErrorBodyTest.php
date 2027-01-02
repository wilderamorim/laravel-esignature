<?php

declare(strict_types=1);

use ElePHPant\ESignature\Drivers\Autentique\ErrorBody;

test('a body that is not an object says nothing', function (mixed $body): void {
    $answer = new ErrorBody($body);

    expect($answer->codes())->toBe([])
        ->and($answer->concernsAccount())->toBeFalse()
        ->and($answer->refusedBeforeRunning())->toBeFalse()
        ->and($answer->isUnknownDocument())->toBeFalse()
        ->and($answer->validationErrors())->toBeNull();
})->with([null, 'text', [[]], [['errors' => 'x']]]);

test('only the messages shaped as a code leave the body', function (): void {
    $answer = new ErrorBody(['errors' => [['message' => 'unauthorized'], ['message' => 'Ann Doe is not allowed'], 'text']]);

    expect($answer->codes())->toBe(['unauthorized'])
        ->and($answer->concernsAccount())->toBeTrue();
});

test('errors refused the query only when there is no data, even a null one', function (): void {
    expect((new ErrorBody(['errors' => ['x']]))->refusedBeforeRunning())->toBeTrue()
        ->and((new ErrorBody(['errors' => ['x'], 'data' => null]))->refusedBeforeRunning())->toBeFalse();
});

test('the first validation error gives its fields, cleaned', function (): void {
    $answer = new ErrorBody(['errors' => [
        ['extensions' => ['category' => 'graphql']],
        ['extensions' => ['category' => 'validation', 'validation' => ['signers.1.email' => ['required', 'Ann Doe']]]],
        ['extensions' => ['category' => 'validation', 'validation' => ['name' => ['required']]]],
    ]]);

    expect($answer->validationErrors())->toBe(['signers.1.email' => ['required', 'invalid']]);
});
