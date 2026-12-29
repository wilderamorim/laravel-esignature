<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** A read failed: network, server error or an answer that cannot be read. */
final class ProviderUnavailable extends ESignatureException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
