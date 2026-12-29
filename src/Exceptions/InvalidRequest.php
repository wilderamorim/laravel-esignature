<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** The request was refused by the local validation or by the provider. */
final class InvalidRequest extends ESignatureException
{
    /**
     * @param  array<string, list<string>>  $errors  messages by field
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
