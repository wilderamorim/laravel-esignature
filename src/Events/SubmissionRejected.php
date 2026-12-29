<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use ElePHPant\ESignature\Data\Submission;

/** Dispatched when the provider refused and nothing was created. */
final readonly class SubmissionRejected
{
    public function __construct(public Submission $submission) {}
}
