<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

use DateTimeImmutable;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Enums\Trust;

/** Something about the request changed. $request is null when the webhook is about a single signer. */
final readonly class RequestUpdated extends BaseProviderEvent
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
        public ?RemoteRequest $request,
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

        /** @phpstan-var array{request: ?RemoteRequest} $data */
        $this->request = $data['request'];
    }
}
