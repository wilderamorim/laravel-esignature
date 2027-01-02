<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Data\MultipartValue;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasMultipartBody;
use SensitiveParameter;

/**
 * Creates the document from a file. The safe goes in the path, so the caller checks its characters.
 *
 * @internal
 */
final class UploadDocument extends Request implements HasBody
{
    use HasMultipartBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $safe,
        #[SensitiveParameter]
        private readonly string $contents,
        private readonly string $filename,
        private readonly ?string $folder = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/documents/{$this->safe}/upload";
    }

    /**
     * @return list<MultipartValue>
     */
    protected function defaultBody(): array
    {
        $parts = [new MultipartValue('file', $this->contents, $this->filename)];

        if ($this->folder !== null) {
            $parts[] = new MultipartValue('uuid_folder', $this->folder);
        }

        return $parts;
    }
}
