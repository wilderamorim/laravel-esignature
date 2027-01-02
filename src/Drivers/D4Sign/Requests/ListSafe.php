<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * One page of the documents of a safe. The safe goes in the path, so the caller checks its characters.
 *
 * @internal
 */
final class ListSafe extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $safe,
        private readonly int $page,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->safe}/safe";
    }

    /**
     * @return array<string, int>
     */
    protected function defaultQuery(): array
    {
        return ['pg' => $this->page];
    }
}
