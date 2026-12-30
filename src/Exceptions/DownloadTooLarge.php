<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

final class DownloadTooLarge extends ESignatureException
{
    public function __construct(
        string $message,
        public readonly int $maxBytes,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
