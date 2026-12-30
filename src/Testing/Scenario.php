<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

/**
 * What the provider behind a driver has to do in a test of DriverContractTestCase. arrange() gets one and fakes it.
 */
enum Scenario: string
{
    /** submit() succeeds. */
    case SubmitSucceeds = 'submit_succeeds';

    /**
     * The provider refuses the submission and creates nothing: submit() raises ProviderRejected. The reads that resume()
     * makes afterwards are answered, and find nothing.
     */
    case SubmitRejected = 'submit_rejected';

    /**
     * The submission gets no answer: submit() raises UnknownOutcome. The reads that resume() makes afterwards are
     * answered.
     */
    case SubmitOutcomeUnknown = 'submit_outcome_unknown';

    /** The provider limits the rate of the submission: submit() raises RateLimited. */
    case SubmitRateLimited = 'submit_rate_limited';

    /** submit() succeeds, and the submitted request then reads as pending, with the title of request(). */
    case RequestPending = 'request_pending';

    /** The provider does not know any id: find() raises RequestNotFound. */
    case RequestMissing = 'request_missing';

    /** submit() succeeds, and download() of the signed file of that request raises ArtifactNotAvailable. */
    case SignedNotAvailable = 'signed_not_available';
}
