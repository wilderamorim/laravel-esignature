<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use DateTimeImmutable;
use DateTimeInterface;
use ElePHPant\ESignature\Contracts\DriverOptions;

final readonly class SignatureRequest
{
    /**
     * @param  list<Document>  $documents
     * @param  list<Signer>  $signers
     */
    public function __construct(
        public string $title,
        public array $documents = [],
        public array $signers = [],
        public ?string $message = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?DriverOptions $options = null,
    ) {}

    public static function make(string $title): self
    {
        return new self($title);
    }

    public function document(Document $document): self
    {
        return $this->with(documents: [...$this->documents, $document]);
    }

    public function signer(Signer $signer): self
    {
        return $this->with(signers: [...$this->signers, $signer]);
    }

    public function message(string $message): self
    {
        return $this->with(message: $message);
    }

    public function expiresAt(DateTimeInterface $expiresAt): self
    {
        return $this->with(expiresAt: DateTimeImmutable::createFromInterface($expiresAt));
    }

    public function options(DriverOptions $options): self
    {
        return $this->with(options: $options);
    }

    /**
     * @param  list<Document>|null  $documents
     * @param  list<Signer>|null  $signers
     */
    private function with(
        ?array $documents = null,
        ?array $signers = null,
        ?string $message = null,
        ?DateTimeImmutable $expiresAt = null,
        ?DriverOptions $options = null,
    ): self {
        return new self(
            $this->title,
            $documents ?? $this->documents,
            $signers ?? $this->signers,
            $message ?? $this->message,
            $expiresAt ?? $this->expiresAt,
            $options ?? $this->options,
        );
    }
}
