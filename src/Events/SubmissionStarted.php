<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use ElePHPant\ESignature\Data\Submission;

/** Dispatched before the call to the provider. Persist the submission in a synchronous listener. */
final readonly class SubmissionStarted
{
    public function __construct(public Submission $submission) {}
}
