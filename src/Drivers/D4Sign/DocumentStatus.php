<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Enums\Status;

/**
 * The "statusId" of a document, which comes as text or as a number. A refusal and an expired deadline cancel the
 * document, as D4Sign documents it, so Declined and Expired are never given.
 *
 * @internal
 */
final class DocumentStatus
{
    private const STATUSES = [
        1 => Status::Processing,
        2 => Status::Draft,
        3 => Status::Pending,
        4 => Status::Completed,
        6 => Status::Canceled,
    ];

    public static function of(mixed $statusId): Status
    {
        return is_int($statusId) || is_string($statusId)
            ? self::STATUSES[$statusId] ?? Status::Unknown
            : Status::Unknown;
    }
}
