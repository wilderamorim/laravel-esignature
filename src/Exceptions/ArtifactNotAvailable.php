<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

use ElePHPant\ESignature\Enums\Artifact;

/** The file is not available: not yet, or never for a document that ended without it. */
final class ArtifactNotAvailable extends ESignatureException
{
    public function __construct(
        string $message,
        public readonly Artifact $artifact,
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
