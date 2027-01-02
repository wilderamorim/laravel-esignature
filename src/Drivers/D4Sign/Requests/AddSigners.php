<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;

/**
 * Adds signers to a document. Sent again, it repeats the lines.
 *
 * @internal
 */
final class AddSigners extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  list<array<string, string>>  $signers
     */
    public function __construct(
        private readonly string $id,
        #[SensitiveParameter]
        private readonly array $signers,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->id}/createlist";
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['signers' => $this->signers];
    }
}
