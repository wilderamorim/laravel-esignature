<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use ElePHPant\ESignature\Data\Submission;

/** Dispatched when a step of the submission succeeded. */
final readonly class SubmissionStepCompleted
{
    public function __construct(public Submission $submission) {}
}
