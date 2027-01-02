<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;

/**
 * Removes one line of a signer.
 *
 * @internal
 */
final class RemoveSigner extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $id,
        #[SensitiveParameter]
        private readonly string $email,
        private readonly string $key,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->id}/removeemaillist";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return ['email-signer' => $this->email, 'key-signer' => $this->key];
    }
}
