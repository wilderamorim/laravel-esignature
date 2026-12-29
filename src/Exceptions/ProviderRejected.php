<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** The provider refused and nothing was created. */
final class ProviderRejected extends ESignatureException
{
    /**
     * @param  list<string>  $codes
     */
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly array $codes = [],
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
