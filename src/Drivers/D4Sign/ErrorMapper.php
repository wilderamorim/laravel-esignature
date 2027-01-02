<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\PartialSubmission;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use SensitiveParameter;

/**
 * Says why a call failed. D4Sign has no error code, so some answers are told apart by their text, which is read by
 * ErrorBody and never copied.
 *
 * @internal
 */
final readonly class ErrorMapper
{
    /**
     * The reason of a PartialSubmission, by what stopped it. Anything else is unknown.
     *
     * @phpstan-var array<class-string<ESignatureException>, 'rate_limited'|'rejected'|'account'>
     */
    private const REASONS = [
        RateLimited::class => 'rate_limited',
        PlanOrPermission::class => 'account',
        ProviderRejected::class => 'rejected',
        RequestNotFound::class => 'rejected',
    ];

    public function __construct(public string $connection) {}

    /** The document exists and a step after the upload failed. */
    public function partial(#[SensitiveParameter] ESignatureException $cause, Submission $submission): PartialSubmission
    {
        return new PartialSubmission(
            'The document was created and the submission stopped. Do not submit it again: use resume(). '
            .$cause->getMessage(),
            $submission,
            self::REASONS[$cause::class] ?? 'unknown',
            $cause instanceof RateLimited ? $cause->retryAfter : null,
            $this->connection,
        );
    }

    /**
     * For a call without the answer that was expected. On a write, ProviderUnavailable means that it may have
     * happened; the other exceptions are a refusal.
     *
     * @param  mixed  $body  the decoded JSON, or null when it could not be read
     */
    public function unread(
        int $status,
        #[SensitiveParameter]
        mixed $body,
        ?RequestReference $reference = null,
    ): ESignatureException {
        $answer = new ErrorBody($body);

        return match (true) {
            $status === 429, $status === 401 && $answer->mentions('tempo limite') => $this->rateLimited(),
            $status === 401, $status === 403 => $this->account(),
            ! $this->isClientError($status) => $this->unavailable($status),
            $reference !== null && $answer->mentions('File not founded') => new RequestNotFound('D4Sign does not know this document.', $reference),
            default => new ProviderRejected('D4Sign refused the request.', $status, [], $this->connection),
        };
    }

    /** A timeout (408) and a closed connection (499) say nothing about the request. */
    private function isClientError(int $status): bool
    {
        return $status >= 400 && $status < 500 && $status !== 408 && $status !== 499;
    }

    /** D4Sign sends no header that says when to try again. */
    private function rateLimited(): RateLimited
    {
        return new RateLimited('D4Sign limits the rate of requests. Try again later.', null, $this->connection);
    }

    private function account(): PlanOrPermission
    {
        return new PlanOrPermission('The D4Sign account or its plan does not allow this.', [], $this->connection);
    }

    private function unavailable(int $status): ProviderUnavailable
    {
        return new ProviderUnavailable('D4Sign did not give a readable answer.', $status, $this->connection);
    }
}
