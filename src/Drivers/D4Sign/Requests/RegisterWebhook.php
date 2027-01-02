<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;

/**
 * Sets the webhook of one document, in the place of the one it had. The address holds the secret.
 *
 * @internal
 */
final class RegisterWebhook extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $id,
        #[SensitiveParameter]
        private readonly string $url,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->id}/webhooks";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return ['url' => $this->url];
    }
}
