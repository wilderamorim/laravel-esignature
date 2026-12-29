<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

use ElePHPant\ESignature\Data\RequestReference;

/** The provider does not know the id, or the document was deleted. */
final class RequestNotFound extends ESignatureException
{
    public function __construct(
        string $message,
        public readonly RequestReference $reference,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection ?? $reference->connection);
    }
}
