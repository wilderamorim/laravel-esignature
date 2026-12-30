<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use ElePHPant\ESignature\Data\Submission;

/** The driver classified the response as a refusal. For HTTP 429, reconcile before resubmitting. */
final readonly class SubmissionRejected
{
    public function __construct(public Submission $submission) {}
}
