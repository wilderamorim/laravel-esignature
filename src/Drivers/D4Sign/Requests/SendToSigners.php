<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;

/**
 * Invites the signers of a document.
 *
 * @internal
 */
final class SendToSigners extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  array<string, string>  $options
     */
    public function __construct(
        private readonly string $id,
        #[SensitiveParameter]
        private readonly array $options,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->id}/sendtosigner";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return $this->options;
    }
}
