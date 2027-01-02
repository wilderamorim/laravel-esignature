<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use Illuminate\Support\Facades\Date;

/**
 * What can be refused before anything is sent. It makes no HTTP call.
 *
 * @internal
 */
final readonly class RequestValidator
{
    public function __construct(private string $connection) {}

    /**
     * @return string the contents of the document, read once
     *
     * @throws InvalidRequest|UnsupportedFeature
     */
    public function validate(SignatureRequest $request, int $maxFileBytes): string
    {
        $this->assertSupported($request);

        $document = $request->documents[0] ?? null;
        $contents = $document?->contents() ?? '';

        // Each part has its own fields, so the union keeps them all.
        $errors = $this->titleErrors($request)
            + $this->documentErrors($document, $contents, $maxFileBytes)
            + $this->signerListErrors($request->signers)
            + $this->expiryErrors($request)
            + $this->optionErrors($request);

        if ($errors !== []) {
            throw new InvalidRequest('The request is not valid for Autentique.', $errors, $this->connection);
        }

        return $contents;
    }

    /**
     * @throws UnsupportedFeature
     */
    private function assertSupported(SignatureRequest $request): void
    {
        if (count($request->documents) > 1) {
            throw $this->unsupported('Autentique takes one document per request.', 'multiple_documents');
        }

        $this->assertSupportedOrder($request->signers);
    }

    /**
     * @param  list<Signer>  $signers
     *
     * @throws UnsupportedFeature
     */
    private function assertSupportedOrder(array $signers): void
    {
        $orders = array_filter(
            array_map(static fn (Signer $signer): ?int => $signer->order, $signers),
            static fn (?int $order): bool => $order !== null,
        );

        if ($orders !== [] && (count($orders) !== count($signers) || count(array_unique($orders)) !== count($orders))) {
            throw $this->unsupported('Give every signer a different order, or none.', 'partial_signing_order');
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function titleErrors(SignatureRequest $request): array
    {
        return trim($request->title) === '' ? ['title' => ['A title is required.']] : [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function documentErrors(?Document $document, string $contents, int $maxFileBytes): array
    {
        if ($document === null) {
            return ['documents' => ['A document is required.']];
        }

        /** @var array<string, list<string>> $errors */
        $errors = [];

        // Control characters would reach the headers of the upload.
        if (preg_match('/^[^\x00-\x1F\x7F]+$/D', $document->name()) !== 1) {
            $errors['documents.0.name'][] = 'The file name is empty or has control characters.';
        }

        if (! str_starts_with($contents, '%PDF-')) {
            $errors['documents.0'][] = 'The document is not a PDF file.';
        }

        if (strlen($contents) > $maxFileBytes) {
            $errors['documents.0'][] = "The document is larger than {$maxFileBytes} bytes.";
        }

        return $errors;
    }

    /**
     * @param  list<Signer>  $signers
     * @return array<string, list<string>>
     */
    private function signerListErrors(array $signers): array
    {
        if ($signers === []) {
            return ['signers' => ['At least one signer is required.']];
        }

        /** @var array<string, list<string>> $errors */
        $errors = [];
        $validator = new SignerValidator;

        foreach ($signers as $position => $signer) {
            foreach ($validator->errors($signer) as $field => $message) {
                $errors["signers.{$position}.{$field}"][] = $message;
            }
        }

        return $errors;
    }

    /**
     * @return array<string, list<string>>
     */
    private function expiryErrors(SignatureRequest $request): array
    {
        return $request->expiresAt !== null && $request->expiresAt <= Date::now()
            ? ['expires_at' => ['The deadline has to be in the future.']]
            : [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function optionErrors(SignatureRequest $request): array
    {
        $options = $request->options;

        if ($options === null) {
            return [];
        }

        if (! $options instanceof AutentiqueOptions) {
            return ['options' => ['These are the options of another driver.']];
        }

        return $options->stopOnRejected === true && $options->refusable !== true
            ? ['options.stopOnRejected' => ['It needs refusable to be true.']]
            : [];
    }

    private function unsupported(string $message, string $feature): UnsupportedFeature
    {
        return new UnsupportedFeature($message, $feature, $this->connection);
    }
}
