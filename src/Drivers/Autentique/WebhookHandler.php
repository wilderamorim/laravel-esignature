<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\WebhookResult;
use ElePHPant\ESignature\Enums\Trust;
use ElePHPant\ESignature\Events\ProviderEvent;
use ElePHPant\ESignature\Events\RequestCompleted;
use ElePHPant\ESignature\Events\RequestUpdated;
use ElePHPant\ESignature\Events\SignerDeclined;
use ElePHPant\ESignature\Events\SignerDeliveryFailed;
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Events\SignerViewed;
use ElePHPant\ESignature\Events\UnknownWebhookReceived;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Verifies a webhook of Autentique and turns it into events. Nothing of the body is read before its signature is
 * verified, and nothing of it reaches an exception.
 *
 * @internal
 */
final class WebhookHandler
{
    private const SIGNATURE_HEADER = 'x-autentique-signature';

    private readonly SensitiveParameterValue $secrets;

    /**
     * @param  mixed  $secrets  the list of the configuration, one for each endpoint registered at Autentique
     */
    public function __construct(
        private readonly string $connection,
        #[SensitiveParameter]
        mixed $secrets,
    ) {
        $this->secrets = new SensitiveParameterValue($secrets);
    }

    /**
     * @throws InvalidWebhook
     */
    public function handle(Request $request): WebhookResult
    {
        $body = $request->getContent();
        $this->verify($body, $request->headers->get(self::SIGNATURE_HEADER));

        return new WebhookResult($this->events($body), new Response);
    }

    /** The signature is the HMAC-SHA256 of the raw body, in hexadecimal. */
    private function verify(#[SensitiveParameter] string $body, ?string $signature): void
    {
        $secrets = $this->secrets->getValue();
        $configured = false;

        foreach (is_array($secrets) ? $secrets : [] as $secret) {
            // With an empty key anybody could sign.
            if (! is_string($secret) || trim($secret) === '') {
                continue;
            }

            $configured = true;

            if (hash_equals(hash_hmac('sha256', $body, $secret), (string) $signature)) {
                return;
            }
        }

        throw new InvalidWebhook(
            $configured ? 'The signature of the webhook is missing or wrong.' : 'No webhook secret is configured.',
            $this->connection,
        );
    }

    /**
     * @return list<ProviderEvent> none for the signature of the owner of the account
     */
    private function events(#[SensitiveParameter] string $body): array
    {
        $raw = $this->list(json_decode($body, true));

        // The body repeats the address of the endpoint, whose path may be a secret of the application.
        unset($raw['url']);

        $event = $this->list($raw['event'] ?? null);
        $data = $this->list($event['data'] ?? null);
        $type = $this->text($event['type'] ?? null) ?? '';
        $id = $this->text($event['id'] ?? null);
        $occurredAt = (new ResponseMapper)->date($event['created_at'] ?? null);
        $dedupKey = 'autentique:'.($id ?? 'sha256:'.hash('sha256', $body));

        $unknown = [new UnknownWebhookReceived(
            $this->connection, $dedupKey, $type, null, $occurredAt, Trust::Payload, $raw,
        )];

        if ($id === null) {
            return $unknown;
        }

        switch ($type) {
            case 'document.created':
            case 'document.updated':
            case 'document.deleted':
            case 'document.finished':
                if ($this->text($data['id'] ?? null) === null) {
                    return $unknown;
                }

                $remote = (new ResponseMapper)->webhookDocument($data, $this->connection);
                $class = $type === 'document.finished' ? RequestCompleted::class : RequestUpdated::class;

                return [new $class(
                    $this->connection, $dedupKey, $type, $remote->reference, $occurredAt, Trust::Payload, $remote, $raw,
                )];

            case 'signature.created':
            case 'signature.updated':
            case 'signature.deleted':
            case 'signature.viewed':
            case 'signature.accepted':
            case 'signature.rejected':
            case 'signature.delivery_failed':
                if (! array_key_exists('action', $data)) {
                    return $unknown;
                }

                // The owner of the account has a signature without an action, and is not a signer of the request.
                if ($data['action'] === null) {
                    return [];
                }

                $document = $this->text($data['document'] ?? null);

                if ($document === null || $this->text($data['public_id'] ?? null) === null) {
                    return $unknown;
                }

                $reference = new RequestReference($this->connection, $document);
                $signer = (new ResponseMapper)->webhookSigner($data);
                $class = match ($type) {
                    'signature.viewed' => SignerViewed::class,
                    'signature.accepted' => SignerSigned::class,
                    'signature.rejected' => SignerDeclined::class,
                    'signature.delivery_failed' => SignerDeliveryFailed::class,
                    default => null,
                };

                return [$class === null
                    ? new RequestUpdated(
                        $this->connection, $dedupKey, $type, $reference, $occurredAt, Trust::Payload, null, $raw,
                    )
                    : new $class(
                        $this->connection, $dedupKey, $type, $reference, $occurredAt, Trust::Payload, $signer, $raw,
                    )];

            default:
                return $unknown;
        }
    }

    /**
     * @return array<mixed>
     */
    private function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
