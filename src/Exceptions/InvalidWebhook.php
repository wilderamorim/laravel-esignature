<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** The webhook has no signature, a wrong one, or no secret is configured. */
final class InvalidWebhook extends ESignatureException
{
    public function __construct(
        string $message,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
