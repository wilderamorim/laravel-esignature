<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique\Requests;

use JsonException;
use Saloon\Contracts\Body\HasBody;
use Saloon\Data\MultipartValue;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasMultipartBody;

/**
 * The createDocument mutation, with the file, as a GraphQL multipart request.
 *
 * @internal
 */
final class CreateDocument extends Request implements HasBody
{
    use HasMultipartBody;

    private const QUERY = <<<'GRAPHQL'
        mutation CreateDocument($sandbox: Boolean!, $document: DocumentInput!, $signers: [SignerInput!]!, $file: Upload!, $folderId: UUID) {
          createDocument(sandbox: $sandbox, document: $document, signers: $signers, file: $file, folder_id: $folderId) {
            id name refusable stop_on_rejected sortable created_at deadline_at deleted_at
            signatures_count signed_count rejected_count
            files { original signed }
            signatures {
              public_id name email action { name } link { short_link } user { name email }
              viewed { created_at } signed { created_at } rejected { created_at reason }
            }
          }
        }
        GRAPHQL;

    protected Method $method = Method::POST;

    private readonly string $operations;

    /**
     * @param  array<string, mixed>  $variables
     *
     * @throws JsonException when a text of the request is not valid UTF-8, before anything is sent
     */
    public function __construct(array $variables, private readonly string $contents, private readonly string $filename)
    {
        $this->operations = json_encode(['query' => self::QUERY, 'variables' => $variables], JSON_THROW_ON_ERROR);
    }

    public function resolveEndpoint(): string
    {
        return '';
    }

    /**
     * @return list<MultipartValue>
     */
    protected function defaultBody(): array
    {
        return [
            new MultipartValue('operations', $this->operations),
            new MultipartValue('map', '{"file":["variables.file"]}'),
            new MultipartValue('file', $this->contents, $this->filename),
        ];
    }
}
