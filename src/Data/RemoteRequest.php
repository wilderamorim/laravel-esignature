<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use DateTimeImmutable;
use ElePHPant\ESignature\Enums\Status;

/**
 * A request as the provider reports it.
 */
final readonly class RemoteRequest
{
    /**
     * @param  list<SignerState>  $signers
     * @param  array<mixed>  $raw  the answer of the provider, which is not serialized
     */
    public function __construct(
        public RequestReference $reference,
        public ?string $title,
        public Status $status,
        public ?string $providerStatus,   // null for Autentique: it has no status field
        public int $signerCount,
        public int $signedCount,
        public int $declinedCount,
        public array $signers,
        public ?DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $expiresAt,
        public array $raw = [],
    ) {}

    /**
     * @return array<mixed>
     */
    public function __debugInfo(): array
    {
        return ['raw' => $this->raw === [] ? [] : Mask::of('raw')] + get_object_vars($this);
    }

    /**
     * @return array<mixed> without $raw
     */
    public function __serialize(): array
    {
        $data = get_object_vars($this);
        unset($data['raw']);

        return $data;
    }

    /**
     * @param  array<mixed>  $data
     *
     * @phpstan-param array{
     *     reference: RequestReference,
     *     title: ?string,
     *     status: Status,
     *     providerStatus: ?string,
     *     signerCount: int,
     *     signedCount: int,
     *     declinedCount: int,
     *     signers: list<SignerState>,
     *     createdAt: ?DateTimeImmutable,
     *     expiresAt: ?DateTimeImmutable,
     * } $data
     */
    public function __unserialize(array $data): void
    {
        $this->reference = $data['reference'];
        $this->title = $data['title'];
        $this->status = $data['status'];
        $this->providerStatus = $data['providerStatus'];
        $this->signerCount = $data['signerCount'];
        $this->signedCount = $data['signedCount'];
        $this->declinedCount = $data['declinedCount'];
        $this->signers = $data['signers'];
        $this->createdAt = $data['createdAt'];
        $this->expiresAt = $data['expiresAt'];
        $this->raw = [];
    }
}
