<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Contracts;

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;

interface Driver
{
    public function connection(): string;

    /**
     * Pure: no HTTP call.
     *
     * @throws InvalidRequest|UnsupportedFeature
     */
    public function validate(SignatureRequest $request): void;

    /** Not idempotent: calling twice creates two documents. */
    public function submit(SignatureRequest $request): Submission;

    /** Confirms a submission. Never creates a document and never adopts one by guess. */
    public function resume(Submission $submission, SignatureRequest $request): Submission;

    public function find(RequestReference $reference): RemoteRequest;

    /** Returns the file contents. Signed does not mean completed. */
    public function download(RequestReference $reference, Artifact $artifact): string;
}
