<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * One document by its id.
 *
 * @internal
 */
final class GetDocument extends Request implements HasBody
{
    use HasJsonBody;

    /** What a RemoteRequest is made of. The creation asks for the same. */
    public const FIELDS = <<<'GRAPHQL'
        id name refusable stop_on_rejected sortable created_at deadline_at deleted_at
        signatures_count signed_count rejected_count
        files { original signed }
        signatures {
          public_id name email delivery_method action { name } link { short_link } user { name email }
          viewed { created_at } signed { created_at } rejected { created_at reason }
        }
        GRAPHQL;

    protected Method $method = Method::POST;

    public function __construct(private readonly string $id) {}

    public function resolveEndpoint(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return [
            'query' => 'query GetDocument($id: UUID!) { document(id: $id) { '.self::FIELDS.' } }',
            'variables' => ['id' => $this->id],
        ];
    }
}
