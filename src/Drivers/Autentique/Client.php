<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use Closure;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\DownloadFile;
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\SearchDocuments;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\DownloadTooLarge;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use GuzzleHttp\Psr7\Utils;
use Saloon\Exceptions\NoMockResponseFoundException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Throwable;

/**
 * The only place that sends a request and the only one that translates a failure. No exception of the HTTP layer
 * leaves it: those carry the request, with its token, file and signers.
 *
 * @internal
 */
final readonly class Client
{
    public function __construct(
        private AutentiqueConnector $connector,
        private ErrorMapper $errors,
    ) {}

    /**
     * Sends the request once.
     *
     * @return array<mixed> the created document, with a non-empty string "id"
     *
     * @throws ESignatureException a refusal, or UnknownOutcome when the document may exist
     */
    public function createDocument(CreateDocument $request, Submission $submission): array
    {
        try {
            $response = $this->connector->send($request);
            $status = $response->status();
            $retryAfter = $response->header('Retry-After');
            $body = json_decode($response->body(), true);
        } catch (StrayRequestException|NoMockResponseFoundException $exception) {
            // Only raised in tests, before anything is sent.
            throw $exception;
        } catch (Throwable) {
            // Whatever failed, even after the answer, the request may have reached the provider.
            throw $this->unknown($submission);
        }

        $data = is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : [];
        $document = is_array($data['createDocument'] ?? null) ? $data['createDocument'] : [];

        // An id proves the creation, whatever else the answer says.
        if (is_string($document['id'] ?? null) && $document['id'] !== '') {
            return $document;
        }

        throw $this->errors->refusal($status, $body, $retryAfter) ?? $this->unknown($submission);
    }

    /**
     * @return array<mixed> the document, with a non-empty string "id"
     *
     * @throws ESignatureException
     */
    public function document(RequestReference $reference): array
    {
        $data = $this->query(new GetDocument($reference->id), $reference);
        $document = $data['document'] ?? null;

        if ($document === null && array_key_exists('document', $data)) {
            throw new RequestNotFound('Autentique does not know this document.', $reference);
        }

        return is_array($document) && is_string($document['id'] ?? null) && $document['id'] !== ''
            ? $document
            : throw $this->unreadable();
    }

    /**
     * @return list<array<mixed>>
     *
     * @throws ESignatureException
     */
    public function search(SearchDocuments $request): array
    {
        $data = $this->query($request);
        $documents = is_array($data['documents'] ?? null) ? $data['documents']['data'] ?? null : null;

        // An unreadable list is not an empty one, which would say that there is no candidate.
        if (! is_array($documents)) {
            throw $this->unreadable();
        }

        return array_values(array_filter($documents, is_array(...)));
    }

    /**
     * @return string the contents of a PDF file
     *
     * @throws ESignatureException
     */
    public function download(DownloadFile $request, Artifact $artifact, int $maxBytes): string
    {
        $buffer = new DownloadBuffer($maxBytes);
        $request->config()->merge(['sink' => $buffer, 'on_headers' => $buffer->checkHeaders(...)]);

        try {
            [$status, $contents, $retryAfter] = $this->read(static fn (): Response => $request->send(), $buffer);
        } finally {
            $buffer->close();
        }

        if ($status === 425 || $status === 404) {
            throw new ArtifactNotAvailable('The file is not available.', $artifact, $this->errors->connection);
        }

        if ($status === 429) {
            throw $this->errors->rateLimited($retryAfter);
        }

        return $status === 200 && str_starts_with($contents, '%PDF-')
            ? $contents
            : throw new ProviderUnavailable('Autentique did not deliver the file.', $status, $this->errors->connection);
    }

    /**
     * Sends a query once.
     *
     * @param  Request  $request  a GraphQL query
     * @param  ?RequestReference  $reference  the document asked for, when it is one
     * @return array<mixed> the "data" of an answer without errors
     *
     * @throws ESignatureException
     */
    private function query(Request $request, ?RequestReference $reference = null): array
    {
        [$status, $contents, $retryAfter] = $this->read(fn (): Response => $this->connector->send($request));
        $body = json_decode($contents, true);

        if ($status === 200 && is_array($body) && ! isset($body['errors']) && is_array($body['data'] ?? null)) {
            return $body['data'];
        }

        throw $this->errors->unread($status, $body, $retryAfter, $reference);
    }

    /**
     * @param  Closure(): Response  $send
     * @return array{int, string, mixed} the status, the body and the Retry-After header
     *
     * @throws ProviderUnavailable|DownloadTooLarge
     */
    private function read(Closure $send, ?DownloadBuffer $buffer = null): array
    {
        try {
            $response = $send();

            // Saloon mocks and custom senders can supply their own stream instead of writing to the sink.
            if ($buffer !== null) {
                if ($response->getPsrResponse()->getBody() !== $buffer) {
                    $buffer->checkHeaders($response->getPsrResponse());
                    Utils::copyToStream($response->stream(), $buffer);
                }
                $buffer->rewind();
            }

            return [$response->status(), $buffer?->getContents() ?? $response->body(), $response->header('Retry-After')];
        } catch (StrayRequestException|NoMockResponseFoundException $exception) {
            throw $exception;
        } catch (Throwable) {
            $errorResponse = $buffer?->errorResponse();

            if ($errorResponse !== null) {
                return $errorResponse;
            }

            if ($buffer?->exceeded()) {
                throw new DownloadTooLarge(
                    "The file exceeds the download limit of {$buffer->maxBytes} bytes (max_download_bytes).",
                    $buffer->maxBytes,
                    $this->errors->connection,
                );
            }

            throw new ProviderUnavailable('Autentique did not answer.', null, $this->errors->connection);
        }
    }

    private function unreadable(): ProviderUnavailable
    {
        return new ProviderUnavailable('The answer of Autentique could not be read.', 200, $this->errors->connection);
    }

    private function unknown(Submission $submission): UnknownOutcome
    {
        return new UnknownOutcome(
            'Autentique did not confirm the creation: the document may exist. Do not submit it again.',
            $submission,
        );
    }
}
