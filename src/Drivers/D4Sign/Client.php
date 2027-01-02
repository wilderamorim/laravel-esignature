<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\GetDocument;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Transport\ResponseReader;
use Saloon\Http\Response;

/**
 * The only place that sends a request and the only one that translates a failure.
 *
 * @internal
 */
final readonly class Client
{
    public function __construct(
        private D4SignConnector $connector,
        private ErrorMapper $errors,
    ) {}

    /**
     * @return array<mixed> the document, with a non-empty string "uuidDoc"
     *
     * @throws ESignatureException
     */
    public function document(RequestReference $reference): array
    {
        // Other characters could change the address, which carries the keys.
        if (preg_match('/^[A-Za-z0-9-]+$/D', $reference->id) !== 1) {
            throw new RequestNotFound('D4Sign does not know this document.', $reference);
        }

        $reader = new ResponseReader('D4Sign', $this->errors->connection);
        [$status, $contents] = $reader->read(
            fn (): Response => $this->connector->send(new GetDocument($reference->id)),
        );
        $body = json_decode($contents, true);
        $document = is_array($body) ? $body[0] ?? null : null;

        if ($status === 200 && is_array($document) && $this->hasId($document)) {
            return $document;
        }

        throw $this->errors->unread($status, $body, $reference);
    }

    /**
     * @param  array<mixed>  $document
     */
    private function hasId(array $document): bool
    {
        return is_string($document['uuidDoc'] ?? null) && $document['uuidDoc'] !== '';
    }
}
