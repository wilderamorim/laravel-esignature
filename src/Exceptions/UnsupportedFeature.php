<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** The driver does not do what was asked. */
final class UnsupportedFeature extends ESignatureException
{
    public function __construct(
        string $message,
        public readonly string $feature,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
