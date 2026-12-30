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
 * Says which answers to a creation prove that nothing was created, and why a read failed. No message of the provider is copied into an
 * exception unless it looks like a code: the others can quote the data that was sent.
 *
 * @internal
 */
final class ErrorMapper
{
    private const ACCOUNT_CODES = ['unavailable_credits', 'unavailable_verifications_credits', 'unauthorized'];

    public function __construct(public readonly string $connection) {}

    /**
     * For an answer without the id of a document.
     *
     * @param  mixed  $body  the decoded JSON, or null when it could not be read
     * @return ?ESignatureException the refusal, or null when the document may exist
     */
    public function refusal(int $status, #[SensitiveParameter] mixed $body, mixed $retryAfter): ?ESignatureException
    {
        $body = is_array($body) ? $body : [];
        $errors = is_array($body['errors'] ?? null) ? array_values($body['errors']) : [];
        $codes = $this->codes($errors);

        return match (true) {
            // A timeout (408) or a closed connection (499) does not say that the upload was not processed.
            $status >= 500, $status === 408, $status === 499 => null,
            $status === 429 => $this->rateLimited($retryAfter),
            $status === 401, $status === 403 => $this->account($codes),
            $status >= 400 => $this->rejected($status, $codes),
            $status < 200 || $status >= 300 => null,
            default => $this->graphql($status, $body, $errors, $codes),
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
        $body = is_array($body) ? $body : [];
        $errors = is_array($body['errors'] ?? null) ? array_values($body['errors']) : [];
        $codes = $this->codes($errors);

        return match (true) {
            $status === 429 => $this->rateLimited($retryAfter),
            $status === 401, $status === 403 => $this->account($codes),
            $status >= 400 && $status < 500 && $status !== 408 && $status !== 499 => $this->rejected($status, $codes),
            $status < 200 || $status >= 300 => $this->unavailable($status),
            $reference !== null && $this->isUnknownDocument($errors) => new RequestNotFound(
                'Autentique does not know this document.',
                $reference,
            ),
            array_intersect($codes, self::ACCOUNT_CODES) !== [] => $this->account($codes),
            $errors !== [] && ! array_key_exists('data', $body) => $this->rejected($status, $codes),
            default => $this->unavailable($status),
        };
    }

    /**
     * An id that was never created or was deleted answers "document_not_found". One that Autentique cannot read as
     * an id answers an error about the variable.
     *
     * @param  list<mixed>  $errors
     */
    private function isUnknownDocument(array $errors): bool
    {
        foreach ($errors as $error) {
            $message = is_array($error) ? $error['message'] ?? null : null;

            if (is_string($message)
                && ($message === 'document_not_found' || str_starts_with($message, 'Variable "$id" got invalid value'))) {
                return true;
            }
        }

        return false;
    }

    private function unavailable(int $status): ProviderUnavailable
    {
        return new ProviderUnavailable('Autentique could not answer the query.', $status, $this->connection);
    }

    /**
     * GraphQL errors come with HTTP 200.
     *
     * @param  array<mixed>  $body
     * @param  list<mixed>  $errors
     * @param  list<string>  $codes
     */
    private function graphql(int $status, array $body, array $errors, array $codes): ?ESignatureException
    {
        foreach ($errors as $error) {
            $extensions = is_array($error) && is_array($error['extensions'] ?? null) ? $error['extensions'] : [];

            if (($extensions['category'] ?? null) === 'validation') {
                return new InvalidRequest(
                    'Autentique refused the request as invalid.',
                    $this->validation($extensions['validation'] ?? null),
                    $this->connection,
                );
            }
        }

        if (array_intersect($codes, self::ACCOUNT_CODES) !== []) {
            return $this->account($codes);
        }

        // Without "data", the query was refused before anything ran.
        return $errors !== [] && ! array_key_exists('data', $body) ? $this->rejected($status, $codes) : null;
    }

    /**
     * @param  list<string>  $codes
     */
    private function account(array $codes): PlanOrPermission
    {
        return new PlanOrPermission(
            'The Autentique account, its plan or its credits do not allow this.',
            $codes,
            $this->connection,
        );
    }

    /**
     * @param  list<string>  $codes
     */
    private function rejected(int $status, array $codes): ProviderRejected
    {
        return new ProviderRejected('Autentique refused the request.', $status, $codes, $this->connection);
    }

    /**
     * @param  list<mixed>  $errors
     * @return list<string>
     */
    private function codes(array $errors): array
    {
        $codes = [];

        foreach ($errors as $error) {
            $message = is_array($error) ? $error['message'] ?? null : null;

            if (is_string($message) && preg_match('/^[a-z0-9_]{1,64}$/D', $message) === 1) {
                $codes[] = $message;
            }
        }

        return $codes;
    }

    /**
     * @return array<string, list<string>>
     */
    private function validation(mixed $fields): array
    {
        $errors = [];

        foreach (is_array($fields) ? $fields : [] as $field => $messages) {
            foreach ((array) $messages as $message) {
                $errors[$this->safe($field)][] = $this->safe($message);
            }
        }

        return $errors;
    }

    /** Field names and rule codes such as "signers.1.email" and "must_not_be_greater_than_kilobytes:5120". */
    private function safe(mixed $text): string
    {
        return (is_string($text) || is_int($text)) && preg_match('/^[A-Za-z0-9_.:,-]{1,100}$/D', (string) $text) === 1
            ? (string) $text
            : 'invalid';
    }
}
