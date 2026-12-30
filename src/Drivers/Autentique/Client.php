<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use Saloon\Exceptions\NoMockResponseFoundException;
use Saloon\Exceptions\StrayRequestException;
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

    private function unknown(Submission $submission): UnknownOutcome
    {
        return new UnknownOutcome(
            'Autentique did not confirm the creation: the document may exist. Do not submit it again.',
            $submission,
        );
    }
}
