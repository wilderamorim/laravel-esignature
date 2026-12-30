<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\Acme;

/**
 * Stands for the API of an imaginary provider, in memory. A real driver makes these calls over HTTP.
 */
final class AcmeApi
{
    /** "refused", "limited" or "timeout": what happens to the next creation. */
    public ?string $failure = null;

    /** How many calls were made, whatever they did. */
    public int $calls = 0;

    /** @var array<string, string> the title of each document, by id */
    private array $documents = [];

    public function create(string $title): string
    {
        $this->calls++;
        $failure = $this->failure;
        $this->failure = null;

        if ($failure === 'refused' || $failure === 'limited') {
            throw new AcmeError($failure);
        }

        $id = 'acme-'.(count($this->documents) + 1);
        $this->documents[$id] = $title;

        // The document exists, and the answer never arrives.
        return $failure === 'timeout' ? throw new AcmeError('timeout') : $id;
    }

    public function title(string $id): ?string
    {
        $this->calls++;

        return $this->documents[$id] ?? null;
    }

    /**
     * @return list<string> the ids of the documents with that title
     */
    public function search(string $title): array
    {
        $this->calls++;

        return array_keys($this->documents, $title, true);
    }
}
