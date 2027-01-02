<?php

declare(strict_types=1);

use ElePHPant\ESignature\Drivers\D4Sign\DocumentStatus;
use ElePHPant\ESignature\Enums\Status;

test('statusId gives the status, as text or as a number', function (int $id, Status $status): void {
    expect(DocumentStatus::of($id))->toBe($status)
        ->and(DocumentStatus::of((string) $id))->toBe($status);
})->with([
    [1, Status::Processing],
    [2, Status::Draft],
    [3, Status::Pending],
    [4, Status::Completed],
    [5, Status::Unknown],
    [6, Status::Canceled],
    [7, Status::Unknown],
    [0, Status::Unknown],
]);

test('another value is unknown', function (mixed $id): void {
    expect(DocumentStatus::of($id))->toBe(Status::Unknown);
})->with([[null], [''], ['03'], [' 3'], [true], [3.0], [[3]]]);
