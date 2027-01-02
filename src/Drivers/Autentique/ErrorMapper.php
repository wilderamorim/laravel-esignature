<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use SensitiveParameter;

/**
 * Says which answers to a creation prove that nothing was created, and why a read failed. What the body says is read
 * by ErrorBody.
 *
 * @internal
 */
final class ErrorMapper
{
    public function __construct(public readonly string $connection) {}

    /**
     * For an answer without the id of a document.
     *
     * @param  mixed  $body  the decoded JSON, or null when it could not be read
     * @return ?ESignatureException the refusal, or null when the document may exist
     */
    public function refusal(int $status, #[SensitiveParameter] mixed $body, mixed $retryAfter): ?ESignatureException
    {
        $answer = new ErrorBody($body);

        return match (true) {
            // A timeout (408) or a closed connection (499) does not say that the upload was not processed.
            $status >= 500, $status === 408, $status === 499 => null,
            $status === 429 => $this->rateLimited($retryAfter),
            $status === 401, $status === 403 => $this->account($answer),
            $status >= 400 => $this->rejected($status, $answer),
            ! $this->isSuccess($status) => null,
            default => $this->graphql($status, $answer),
        };
    }

    public function rateLimited(mixed $retryAfter): RateLimited
    {
        return new RateLimited(
            'Autentique limits the rate of requests. Try again later.',
            is_string($retryAfter) && ctype_digit($retryAfter) ? (int) $retryAfter : null,
            $this->connection,
        );
    }

    /**
     * For a query that did not give its data.
     *
     * @param  mixed  $body  the decoded JSON, or null when it could not be read
     * @param  ?RequestReference  $reference  the document asked for, when it is one
     */
    public function unread(
        int $status,
        #[SensitiveParameter]
        mixed $body,
        mixed $retryAfter,
        ?RequestReference $reference = null,
    ): ESignatureException {
        $answer = new ErrorBody($body);

        return match (true) {
            $status === 429 => $this->rateLimited($retryAfter),
            $status === 401, $status === 403 => $this->account($answer),
            $this->isClientError($status) => $this->rejected($status, $answer),
            ! $this->isSuccess($status) => $this->unavailable($status),
            default => $this->queryError($status, $answer, $reference),
        };
    }

    private function isSuccess(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    /** A timeout (408) and a closed connection (499) say nothing about the request. */
    private function isClientError(int $status): bool
    {
        return $status >= 400 && $status < 500 && $status !== 408 && $status !== 499;
    }

    /** For a query answered with success and without its data. */
    private function queryError(int $status, #[SensitiveParameter] ErrorBody $answer, ?RequestReference $reference): ESignatureException
    {
        if ($reference !== null && $answer->isUnknownDocument()) {
            return new RequestNotFound('Autentique does not know this document.', $reference);
        }

        return match (true) {
            $answer->concernsAccount() => $this->account($answer),
            $answer->refusedBeforeRunning() => $this->rejected($status, $answer),
            default => $this->unavailable($status),
        };
    }

    private function unavailable(int $status): ProviderUnavailable
    {
        return new ProviderUnavailable('Autentique could not answer the query.', $status, $this->connection);
    }

    /** GraphQL errors come with HTTP 200. */
    private function graphql(int $status, #[SensitiveParameter] ErrorBody $answer): ?ESignatureException
    {
        $fields = $answer->validationErrors();

        return match (true) {
            $fields !== null => new InvalidRequest('Autentique refused the request as invalid.', $fields, $this->connection),
            $answer->concernsAccount() => $this->account($answer),
            $answer->refusedBeforeRunning() => $this->rejected($status, $answer),
            default => null,
        };
    }

    private function account(#[SensitiveParameter] ErrorBody $answer): PlanOrPermission
    {
        return new PlanOrPermission(
            'The Autentique account, its plan or its credits do not allow this.',
            $answer->codes(),
            $this->connection,
        );
    }

    private function rejected(int $status, #[SensitiveParameter] ErrorBody $answer): ProviderRejected
    {
        return new ProviderRejected('Autentique refused the request.', $status, $answer->codes(), $this->connection);
    }
}
