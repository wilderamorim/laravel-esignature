<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** Too many requests. Try again later. */
final class RateLimited extends ESignatureException
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfter = null,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
