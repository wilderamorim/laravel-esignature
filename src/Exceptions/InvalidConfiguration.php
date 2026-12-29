<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** A connection, driver, token or sandbox flag is missing or invalid. */
final class InvalidConfiguration extends ESignatureException
{
    public function __construct(
        string $message,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
