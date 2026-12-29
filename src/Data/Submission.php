<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use DateTimeImmutable;
use ElePHPant\ESignature\Exceptions\InvalidRequest;

/**
 * What the application persists about one submission. It holds no signer, link or personal data besides the title.
 */
final readonly class Submission
{
    private const DATE_FORMAT = 'Y-m-d\\TH:i:s.uP';

    /**
     * @param  list<string>  $documentHashes  SHA-256 of each file, in request order
     */
    public function __construct(
        public string $id,                 // ULID made by the package
        public string $connection,
        public string $title,
        public array $documentHashes,
        public DateTimeImmutable $startedAt,
        public ?string $remoteId = null,
        public ?string $lastStep = null,   // driver-defined; Autentique: "create"
        public bool $completed = false,
        public ?RemoteRequest $remote = null, // not serialized: holds signing links
    ) {}

    public function reference(): ?RequestReference
    {
        return $this->remoteId === null ? null : new RequestReference($this->connection, $this->remoteId);
    }

    /** For an id the application confirmed by itself; resume() then checks it. */
    public function withRemoteId(string $remoteId): self
    {
        return new self(
            $this->id,
            $this->connection,
            $this->title,
            $this->documentHashes,
            $this->startedAt,
            $remoteId,
            $this->lastStep,
            $this->completed,
            // What was read under another id is not this request.
            $remoteId === $this->remoteId ? $this->remote : null,
        );
    }

    /**
     * @return array<string, mixed> without $remote
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'connection' => $this->connection,
            'title' => $this->title,
            'document_hashes' => $this->documentHashes,
            'started_at' => $this->startedAt->format(self::DATE_FORMAT),
            'remote_id' => $this->remoteId,
            'last_step' => $this->lastStep,
            'completed' => $this->completed,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  as written by toArray()
     *
     * @throws InvalidRequest when a key is missing or has another type
     */
    public static function fromArray(array $data): self
    {
        $hashes = self::hashes($data['document_hashes'] ?? null);
        $startedAt = self::date($data['started_at'] ?? null);
        $remoteId = array_key_exists('remote_id', $data) ? $data['remote_id'] : throw self::invalid('remote_id');
        $lastStep = array_key_exists('last_step', $data) ? $data['last_step'] : throw self::invalid('last_step');
        $completed = $data['completed'] ?? null;

        return new self(
            is_string($data['id'] ?? null) ? $data['id'] : throw self::invalid('id'),
            is_string($data['connection'] ?? null) ? $data['connection'] : throw self::invalid('connection'),
            is_string($data['title'] ?? null) ? $data['title'] : throw self::invalid('title'),
            $hashes,
            $startedAt,
            $remoteId === null || is_string($remoteId) ? $remoteId : throw self::invalid('remote_id'),
            $lastStep === null || is_string($lastStep) ? $lastStep : throw self::invalid('last_step'),
            is_bool($completed) ? $completed : throw self::invalid('completed'),
        );
    }

    /**
     * The form kept by serialize(), such as in the payload of a queued job.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        $submission = self::fromArray($data);

        $this->id = $submission->id;
        $this->connection = $submission->connection;
        $this->title = $submission->title;
        $this->documentHashes = $submission->documentHashes;
        $this->startedAt = $submission->startedAt;
        $this->remoteId = $submission->remoteId;
        $this->lastStep = $submission->lastStep;
        $this->completed = $submission->completed;
        $this->remote = null;
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        // A null byte would make createFromFormat() throw a ValueError.
        $date = is_string($value) && ! str_contains($value, "\0")
            ? DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $value)
            : false;

        // A day or an hour that does not exist is only a warning, and rolls over to another date.
        return $date !== false && DateTimeImmutable::getLastErrors() === false ? $date : throw self::invalid('started_at');
    }

    /**
     * @return list<string>
     */
    private static function hashes(mixed $value): array
    {
        $hashes = [];

        foreach (is_array($value) && array_is_list($value) ? $value : throw self::invalid('document_hashes') as $hash) {
            $hashes[] = is_string($hash) ? $hash : throw self::invalid('document_hashes');
        }

        return $hashes;
    }

    private static function invalid(string $key): InvalidRequest
    {
        return new InvalidRequest(
            "The submission data has no valid \"{$key}\".",
            [$key => ['Missing or of another type.']],
        );
    }
}
