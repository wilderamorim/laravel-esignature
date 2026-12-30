<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use DateTimeImmutable;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Enums\Trust;

/** The invitation did not reach a signer. */
final readonly class SignerDeliveryFailed extends BaseProviderEvent
{
    /**
     * @param  array<mixed>  $raw
     */
    public function __construct(
        string $connection,
        string $dedupKey,
        string $providerType,
        ?RequestReference $reference,
        ?DateTimeImmutable $occurredAt,
        Trust $trust,
        public SignerState $signer,
        array $raw = [],
    ) {
        parent::__construct($connection, $dedupKey, $providerType, $reference, $occurredAt, $trust, $raw);
    }

    /**
     * @param  array<mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        parent::__unserialize($data);

        /** @phpstan-var array{signer: SignerState} $data */
        $this->signer = $data['signer'];
    }
}
