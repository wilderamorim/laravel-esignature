<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\WebhookResult;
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

        return new WebhookResult((new WebhookEvents($this->connection, $body))->all(), new Response);
    }

    /** The signature is the HMAC-SHA256 of the raw body, in hexadecimal. */
    private function verify(#[SensitiveParameter] string $body, ?string $signature): void
    {
        $secrets = $this->secrets();

        foreach ($secrets as $secret) {
            if (hash_equals(hash_hmac('sha256', $body, $secret), (string) $signature)) {
                return;
            }
        }

        throw new InvalidWebhook(
            $secrets === [] ? 'No webhook secret is configured.' : 'The signature of the webhook is missing or wrong.',
            $this->connection,
        );
    }

    /**
     * Without the empty ones: with an empty key anybody could sign.
     *
     * @return array<string>
     */
    private function secrets(): array
    {
        $secrets = $this->secrets->getValue();

        return array_filter(
            is_array($secrets) ? $secrets : [],
            static fn (mixed $secret): bool => is_string($secret) && trim($secret) !== '',
        );
    }
}
