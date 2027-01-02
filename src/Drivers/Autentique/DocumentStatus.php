<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use DateTimeImmutable;
use ElePHPant\ESignature\Enums\Status;
use Illuminate\Support\Facades\Date;

/**
 * Derives the status of a document of the API, which has no status field. The first rule that applies.
 *
 * @internal
 */
final class DocumentStatus
{
    /**
     * @param  array<mixed>  $document
     * @param  ?DateTimeImmutable  $deadline  the "deadline_at" of the document, already read
     */
    public static function of(array $document, ?DateTimeImmutable $deadline): Status
    {
        $counters = self::counters($document);

        if ($counters === null) {
            return Status::Unknown;
        }

        [$signatures, $signed, $rejected] = $counters;

        // Derived from the counters. Seen in the sandbox with one signer and, once, with two signing in parallel.
        if ($signed >= $signatures) {
            return Status::Completed;
        }

        if (self::isDeclined($document, $signatures, $signed, $rejected)) {
            return Status::Declined;
        }

        return self::isPast($deadline) ? Status::Expired : Status::Pending;
    }

    /**
     * Null when the counters say nothing: one is missing, there is no signer or the document was deleted. Deleting
     * does not cancel: a deleted document can still be signed.
     *
     * @param  array<mixed>  $document
     *
     * @phpstan-return ?array{int, int, int} signatures, signed and rejected
     */
    private static function counters(array $document): ?array
    {
        if (self::isVoid($document)) {
            return null;
        }

        $signatures = $document['signatures_count'] ?? null;
        $signed = $document['signed_count'] ?? null;
        $rejected = $document['rejected_count'] ?? null;

        return is_int($signatures) && is_int($signed) && is_int($rejected) ? [$signatures, $signed, $rejected] : null;
    }

    /**
     * Without signers, or deleted.
     *
     * @param  array<mixed>  $document
     */
    private static function isVoid(array $document): bool
    {
        $deletedAt = $document['deleted_at'] ?? null;

        return ($document['signatures_count'] ?? null) === 0 || (is_string($deletedAt) && $deletedAt !== '');
    }

    /**
     * One refusal is enough when it stops the document, and otherwise once every signer has answered.
     *
     * @param  array<mixed>  $document
     */
    private static function isDeclined(array $document, int $signatures, int $signed, int $rejected): bool
    {
        return $rejected > 0
            && (($document['stop_on_rejected'] ?? null) === true || $signed + $rejected >= $signatures);
    }

    private static function isPast(?DateTimeImmutable $deadline): bool
    {
        return $deadline !== null && $deadline <= Date::now();
    }
}
