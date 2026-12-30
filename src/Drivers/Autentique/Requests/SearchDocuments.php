<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * The first page of the documents whose name contains a text. Without a folder, documents inside folders are not listed.
 *
 * @internal
 */
final class SearchDocuments extends Request implements HasBody
{
    use HasJsonBody;

    private const QUERY = <<<'GRAPHQL'
        query SearchDocuments($name: String, $folderId: UUID, $onlySandbox: Boolean) {
          documents(limit: 60, page: 1, name: $name, folder_id: $folderId, onlySandbox: $onlySandbox) {
            data {
              id name created_at
              signatures { public_id name email delivery_method action { name } link { short_link } user { name email } }
            }
          }
        }
        GRAPHQL;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $name,
        private readonly ?string $folderId,
        private readonly bool $sandbox,
    ) {}

    public function resolveEndpoint(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        $variables = ['name' => $this->name];

        if ($this->folderId !== null && $this->folderId !== '') {
            $variables['folderId'] = $this->folderId;
        }

        // Test documents are left out of the list unless asked for.
        if ($this->sandbox) {
            $variables['onlySandbox'] = true;
        }

        return ['query' => self::QUERY, 'variables' => $variables];
    }
}
