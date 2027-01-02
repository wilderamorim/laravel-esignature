<?php

declare(strict_types=1);

use ElePHPant\ESignature\Drivers\Autentique\DocumentStatus;
use ElePHPant\ESignature\Enums\Status;

test('the first rule that applies gives the status', function (array $changes, ?string $deadline, Status $status): void {
    $document = $changes + ['signatures_count' => 2, 'signed_count' => 0, 'rejected_count' => 0];

    expect(DocumentStatus::of($document, $deadline === null ? null : new DateTimeImmutable($deadline)))->toBe($status);
})->with([
    'a counter that is not a number' => [['signed_count' => '1'], null, Status::Unknown],
    'no signer' => [['signatures_count' => 0], null, Status::Unknown],
    'deleted, although signed' => [['signed_count' => 2, 'deleted_at' => '2030-01-01'], null, Status::Unknown],
    'signed by all, although past' => [['signed_count' => 2], '2000-01-01', Status::Completed],
    'a refusal that stops' => [['rejected_count' => 1, 'stop_on_rejected' => true], null, Status::Declined],
    'a refusal, with an answer missing' => [['rejected_count' => 1], null, Status::Pending],
    'every answer, one a refusal' => [['signed_count' => 1, 'rejected_count' => 1], null, Status::Declined],
    'past' => [[], '2000-01-01', Status::Expired],
    'waiting' => [[], '2999-01-01', Status::Pending],
]);
