<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\Submission;

/** The write may or may not have happened. Never call submit again because of it: use resume. */
final class UnknownOutcome extends ESignatureException
{
    /**
     * @param  list<RequestReference>  $candidates  requests that may be the one submitted
     */
    public function __construct(
        string $message,
        public readonly Submission $submission,
        public readonly array $candidates = [],
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection ?? $submission->connection);
    }
}
