<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

use ElePHPant\ESignature\Data\Submission;

/**
 * A submission sent in steps stopped after the document was created. Never call submit again because of it: use
 * resume.
 */
final class PartialSubmission extends UnknownOutcome
{
    /**
     * @param  ?string  $reason  why the next step did not happen
     * @param  ?int  $retryAfter  seconds to wait before resume(), when the provider says so
     *
     * @phpstan-param 'rate_limited'|'rejected'|'account'|'unknown'|null $reason
     */
    public function __construct(
        string $message,
        Submission $submission,
        public readonly ?string $reason = null,
        public readonly ?int $retryAfter = null,
        ?string $connection = null,
    ) {
        parent::__construct($message, $submission, [], $connection);
    }
}
