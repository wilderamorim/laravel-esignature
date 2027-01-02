<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use SensitiveParameter;

/**
 * The text of a failed answer, which D4Sign writes in one of three places. It is only searched, never shown: it can
 * quote what was sent.
 *
 * @internal
 */
final readonly class ErrorBody
{
    private const KEYS = ['Error', 'message', 'error'];

    private string $text;

    /**
     * @param  mixed  $body  the decoded JSON, or null when it could not be read
     */
    public function __construct(#[SensitiveParameter] mixed $body)
    {
        $fields = is_array($body) ? array_intersect_key($body, array_flip(self::KEYS)) : [];

        $this->text = implode("\n", array_filter($fields, is_string(...)));
    }

    /** Without regard to case. */
    public function mentions(string $phrase): bool
    {
        return stripos($this->text, $phrase) !== false;
    }
}
