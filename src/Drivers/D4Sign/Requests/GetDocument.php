<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * One document and its signers. The id goes in the path, so the caller checks its characters.
 *
 * @internal
 */
final class GetDocument extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $id) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->id}/list";
    }
}
