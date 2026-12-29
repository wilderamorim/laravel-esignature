<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

use RuntimeException;

/**
 * The base of every exception of the package. None takes a previous Throwable: those of the HTTP layer carry the
 * request, with its token, file and signers.
 */
abstract class ESignatureException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $connection = null,
    ) {
        parent::__construct($message);
    }
}
