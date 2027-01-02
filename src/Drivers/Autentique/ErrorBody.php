<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use SensitiveParameter;

/**
 * What the body of a failed answer says. No message of the provider leaves it unless it looks like a code: the others
 * can quote the data that was sent.
 *
 * @internal
 */
final readonly class ErrorBody
{
    private const ACCOUNT_CODES = ['unavailable_credits', 'unavailable_verifications_credits', 'unauthorized'];

    /** @var array<mixed> */
    private array $body;

    /** @var list<mixed> */
    private array $errors;

    /**
     * @param  mixed  $body  the decoded JSON, or null when it could not be read
     */
    public function __construct(#[SensitiveParameter] mixed $body)
    {
        $this->body = is_array($body) ? $body : [];
        $this->errors = is_array($this->body['errors'] ?? null) ? array_values($this->body['errors']) : [];
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_values(array_filter(
            $this->messages(),
            static fn (string $message): bool => preg_match('/^[a-z0-9_]{1,64}$/D', $message) === 1,
        ));
    }

    public function concernsAccount(): bool
    {
        return array_intersect($this->codes(), self::ACCOUNT_CODES) !== [];
    }

    /** Errors without "data": the query was refused before anything ran. */
    public function refusedBeforeRunning(): bool
    {
        return $this->errors !== [] && ! array_key_exists('data', $this->body);
    }

    /**
     * An id that was never created or was deleted answers "document_not_found". One that Autentique cannot read as
     * an id answers an error about the variable.
     */
    public function isUnknownDocument(): bool
    {
        foreach ($this->messages() as $message) {
            if ($message === 'document_not_found' || str_starts_with($message, 'Variable "$id" got invalid value')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> the texts of the errors, as the provider wrote them
     */
    private function messages(): array
    {
        $messages = [];

        foreach ($this->errors as $error) {
            $message = is_array($error) ? $error['message'] ?? null : null;

            if (is_string($message)) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * @return ?array<string, list<string>> the refused fields of the first validation error, or null without one
     */
    public function validationErrors(): ?array
    {
        foreach ($this->errors as $error) {
            $extensions = is_array($error) && is_array($error['extensions'] ?? null) ? $error['extensions'] : [];

            if (($extensions['category'] ?? null) === 'validation') {
                return $this->validation($extensions['validation'] ?? null);
            }
        }

        return null;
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
