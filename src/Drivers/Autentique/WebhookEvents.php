<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use DateTimeImmutable;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Enums\Trust;
use ElePHPant\ESignature\Events\ProviderEvent;
use ElePHPant\ESignature\Events\RequestCompleted;
use ElePHPant\ESignature\Events\RequestUpdated;
use ElePHPant\ESignature\Events\SignerDeclined;
use ElePHPant\ESignature\Events\SignerDeliveryFailed;
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Events\SignerViewed;
use ElePHPant\ESignature\Events\UnknownWebhookReceived;
use SensitiveParameter;

/**
 * The events of one webhook body of Autentique. The signature of the body has to be verified before.
 *
 * @internal
 */
final class WebhookEvents
{
    private const DOCUMENT_TYPES = ['document.created', 'document.updated', 'document.deleted', 'document.finished'];

    private const SIGNATURE_TYPES = [
        'signature.created',
        'signature.updated',
        'signature.deleted',
        'signature.viewed',
        'signature.accepted',
        'signature.rejected',
        'signature.delivery_failed',
    ];

    /** The signature types with an event of their own; the others only say that the request changed. */
    private const SIGNER_EVENTS = [
        'signature.viewed' => SignerViewed::class,
        'signature.accepted' => SignerSigned::class,
        'signature.rejected' => SignerDeclined::class,
        'signature.delivery_failed' => SignerDeliveryFailed::class,
    ];

    /** @var array<mixed> */
    private readonly array $raw;

    /** @var array<mixed> */
    private readonly array $data;

    private readonly string $type;

    private readonly ?string $id;

    private readonly ?DateTimeImmutable $occurredAt;

    private readonly string $dedupKey;

    public function __construct(
        private readonly string $connection,
        #[SensitiveParameter]
        string $body,
    ) {
        $raw = json_decode($body, true);
        $raw = is_array($raw) ? $raw : [];

        // The body repeats the address of the endpoint, whose path may be a secret of the application.
        unset($raw['url']);

        $event = $this->list($raw, 'event');

        $this->raw = $raw;
        $this->data = $this->list($event, 'data');
        $this->type = $this->text($event, 'type') ?? '';
        $this->id = $this->text($event, 'id');
        $this->occurredAt = (new ResponseMapper)->date($event['created_at'] ?? null);
        $this->dedupKey = 'autentique:'.($this->id ?? 'sha256:'.hash('sha256', $body));
    }

    /**
     * @return list<ProviderEvent> none for the signature of the owner of the account
     */
    public function all(): array
    {
        return match (true) {
            $this->id === null => $this->unknown(),
            in_array($this->type, self::DOCUMENT_TYPES, true) => $this->ofDocument(),
            in_array($this->type, self::SIGNATURE_TYPES, true) => $this->ofSignature(),
            default => $this->unknown(),
        };
    }

    /**
     * @return list<ProviderEvent>
     */
    private function ofDocument(): array
    {
        if ($this->text($this->data, 'id') === null) {
            return $this->unknown();
        }

        $remote = (new ResponseMapper)->webhookDocument($this->data, $this->connection);
        $class = $this->type === 'document.finished' ? RequestCompleted::class : RequestUpdated::class;

        return [new $class(
            $this->connection, $this->dedupKey, $this->type, $remote->reference, $this->occurredAt, Trust::Payload, $remote, $this->raw,
        )];
    }

    /**
     * @return list<ProviderEvent>
     */
    private function ofSignature(): array
    {
        if (! array_key_exists('action', $this->data)) {
            return $this->unknown();
        }

        // The owner of the account has a signature without an action, and is not a signer of the request.
        if ($this->data['action'] === null) {
            return [];
        }

        $document = $this->text($this->data, 'document');

        if ($document === null || $this->text($this->data, 'public_id') === null) {
            return $this->unknown();
        }

        return [$this->signatureEvent(new RequestReference($this->connection, $document))];
    }

    private function signatureEvent(RequestReference $reference): ProviderEvent
    {
        $class = self::SIGNER_EVENTS[$this->type] ?? null;

        if ($class === null) {
            return new RequestUpdated(
                $this->connection, $this->dedupKey, $this->type, $reference, $this->occurredAt, Trust::Payload, null, $this->raw,
            );
        }

        $signer = (new ResponseMapper)->webhookSigner($this->data);

        return new $class(
            $this->connection, $this->dedupKey, $this->type, $reference, $this->occurredAt, Trust::Payload, $signer, $this->raw,
        );
    }

    /**
     * @return list<ProviderEvent>
     */
    private function unknown(): array
    {
        return [new UnknownWebhookReceived(
            $this->connection, $this->dedupKey, $this->type, null, $this->occurredAt, Trust::Payload, $this->raw,
        )];
    }

    /**
     * @param  array<mixed>  $from
     * @return array<mixed>
     */
    private function list(array $from, string $key): array
    {
        $value = $from[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<mixed>  $from
     */
    private function text(array $from, string $key): ?string
    {
        $value = $from[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
