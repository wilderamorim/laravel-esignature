<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use Illuminate\Support\Facades\Date;
use SensitiveParameter;

/**
 * What can be refused before anything is sent. It makes no HTTP call.
 *
 * @internal
 */
final readonly class RequestValidator
{
    /** No slash, backslash, quote, control character or character outside the basic plane. */
    private const TITLE = '/^[^\/\\\\"\p{Cc}\x{10000}-\x{10FFFF}]+$/Du';

    /** With ".pdf", the name stays under the 100 where D4Sign cuts it, counted in bytes or in characters. */
    private const MAX_TITLE_BYTES = 96;

    /** The ids of safes and folders. */
    private const ID = '/^[A-Za-z0-9-]+$/D';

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
        $errors = $this->titleErrors($request->title)
            + $this->messageErrors($request->message)
            + $this->documentErrors($document, $contents, $maxFileBytes)
            + $this->signerErrors($request->signers)
            + $this->expiryErrors($request)
            + $this->optionErrors($request);

        if ($errors !== []) {
            throw new InvalidRequest('The request is not valid for D4Sign.', $errors, $this->connection);
        }

        return $contents;
    }

    /**
     * @throws UnsupportedFeature
     */
    private function assertSupported(SignatureRequest $request): void
    {
        if (count($request->documents) > 1) {
            throw $this->unsupported('D4Sign takes one document per request.', 'multiple_documents');
        }

        foreach ($request->signers as $signer) {
            $this->assertSupportedSigner($signer);
        }
    }

    /**
     * @throws UnsupportedFeature
     */
    private function assertSupportedSigner(#[SensitiveParameter] Signer $signer): void
    {
        if ($signer->channel !== null && $signer->channel !== DeliveryChannel::Email) {
            throw $this->unsupported('The D4Sign driver invites by email only.', 'delivery_channel');
        }

        if (trim((string) $signer->cpf) !== '') {
            throw $this->unsupported('D4Sign takes no CPF of a signer.', 'signer_cpf');
        }

        if ($signer->order !== null) {
            throw $this->unsupported('The D4Sign driver does not support a signing order yet.', 'signing_order');
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function titleErrors(string $title): array
    {
        $valid = preg_match(self::TITLE, $title) === 1
            && preg_match('/^\s|\s$/Du', $title) === 0
            && strlen($title) <= self::MAX_TITLE_BYTES;

        return $valid ? [] : ['title' => [
            'The title is the file name: 1 to '.self::MAX_TITLE_BYTES.' bytes, no space at the ends, and no slash,'
            .' backslash, quote, control character or emoji.',
        ]];
    }

    /**
     * @return array<string, list<string>>
     */
    private function messageErrors(?string $message): array
    {
        return $message !== null && preg_match('//u', $message) !== 1
            ? ['message' => ['The message is not valid UTF-8.']]
            : [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function documentErrors(
        ?Document $document,
        #[SensitiveParameter]
        string $contents,
        int $maxFileBytes,
    ): array {
        if ($document === null) {
            return ['documents' => ['A document is required.']];
        }

        /** @var array<string, list<string>> $errors */
        $errors = [];

        // The only barrier: D4Sign accepts a file that is not a PDF.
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
    private function signerErrors(#[SensitiveParameter] array $signers): array
    {
        if ($signers === []) {
            return ['signers' => ['At least one signer is required.']];
        }

        /** @var array<string, list<string>> $errors */
        $errors = [];
        $seen = [];

        foreach ($signers as $position => $signer) {
            $email = strtolower((string) $signer->email);

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors["signers.{$position}.email"][] = 'A valid email is required.';
            } elseif (isset($seen[$email])) {
                // A repeated line keeps the document from completing.
                $errors["signers.{$position}.email"][] = 'Another signer has this email.';
            }

            $seen[$email] = true;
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

        if (! $options instanceof D4SignOptions) {
            return ['options' => ['These are the options of another driver.']];
        }

        /** @var array<string, list<string>> $errors */
        $errors = [];

        foreach (['safe' => $options->safe, 'folder' => $options->folder] as $name => $id) {
            if ($id !== null && preg_match(self::ID, $id) !== 1) {
                $errors["options.{$name}"][] = 'It has to be an id of D4Sign.';
            }
        }

        return $errors;
    }

    private function unsupported(string $message, string $feature): UnsupportedFeature
    {
        return new UnsupportedFeature($message, $feature, $this->connection);
    }
}
