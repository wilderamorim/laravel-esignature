<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use ElePHPant\ESignature\Data\Submission;

/**
 * The provider refused the request and created nothing. HTTP 429 is the exception: it is not known whether the
 * provider had already created the document, so reconcile before resubmitting.
 */
final readonly class SubmissionRejected
{
    public function __construct(public Submission $submission) {}
}
