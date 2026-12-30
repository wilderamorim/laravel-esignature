<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use DateTimeImmutable;
use ElePHPant\ESignature\Data\Mask;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Enums\Trust;

/**
 * What every webhook event carries. The raw body holds personal data: it is masked in dumps and left out of
 * serialize(), such as in the payload of a queued listener.
 */
abstract readonly class BaseProviderEvent implements ProviderEvent
{
    /**
     * @param  string  $dedupKey  the same when the provider repeats the event
     * @param  string  $providerType  such as "signature.accepted"
     * @param  array<mixed>  $raw  the body of the webhook, which is not serialized
     */
    public function __construct(
        public string $connection,
        public string $dedupKey,
        public string $providerType,
        public ?RequestReference $reference,
        public ?DateTimeImmutable $occurredAt,
        public Trust $trust,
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
     * A subclass with properties of its own restores them after calling this one.
     *
     * @param  array<mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        /** @phpstan-var array{connection: string, dedupKey: string, providerType: string, reference: ?RequestReference, occurredAt: ?DateTimeImmutable, trust: Trust} $data */
        $this->connection = $data['connection'];
        $this->dedupKey = $data['dedupKey'];
        $this->providerType = $data['providerType'];
        $this->reference = $data['reference'];
        $this->occurredAt = $data['occurredAt'];
        $this->trust = $data['trust'];
        $this->raw = [];
    }
}
