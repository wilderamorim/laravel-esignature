<?php

declare(strict_types=1);

use ElePHPant\ESignature\Drivers\D4Sign\ErrorBody;

test('it reads the text of the three shapes of an error', function (array $body): void {
    expect((new ErrorBody($body))->mentions('not founded'))->toBeTrue();
})->with([
    [['Error' => 'Safes not founded']],
    [['message' => 'File NOT FOUNDED', 'mensagem_pt' => 'Arquivo']],
    [['status' => false, 'error' => 'File not founded']],
]);

test('nothing else of the body is read', function (mixed $body): void {
    expect((new ErrorBody($body))->mentions('not founded'))->toBeFalse();
})->with([
    [null],
    ['not founded'],
    [[]],
    [['mensagem_pt' => 'not founded']],
    [['error' => ['not founded']]],
    [['not founded']],
]);
