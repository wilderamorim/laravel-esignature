<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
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
        if (count($request->documents) > 1) {
            throw $this->unsupported('Autentique takes one document per request.', 'multiple_documents');
        }

        $this->assertSupportedOrder($request->signers);

        /** @var array<string, list<string>> $errors */
        $errors = [];
        $contents = '';

        if (trim($request->title) === '') {
            $errors['title'][] = 'A title is required.';
        }

        if ($request->documents === []) {
            $errors['documents'][] = 'A document is required.';
        } else {
            $document = $request->documents[0];
            $contents = $document->contents();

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
        }

        if ($request->signers === []) {
            $errors['signers'][] = 'At least one signer is required.';
        }

        foreach ($request->signers as $position => $signer) {
            foreach ($this->signerErrors($signer) as $field => $message) {
                $errors["signers.{$position}.{$field}"][] = $message;
            }
        }

        if ($request->expiresAt !== null && $request->expiresAt <= Date::now()) {
            $errors['expires_at'][] = 'The deadline has to be in the future.';
        }

        if ($request->options !== null && ! $request->options instanceof AutentiqueOptions) {
            $errors['options'][] = 'These are the options of another driver.';
        }

        if ($request->options instanceof AutentiqueOptions
            && $request->options->stopOnRejected === true && $request->options->refusable !== true) {
            $errors['options.stopOnRejected'][] = 'It needs refusable to be true.';
        }

        if ($errors !== []) {
            throw new InvalidRequest('The request is not valid for Autentique.', $errors, $this->connection);
        }

        return $contents;
    }

    /**
     * @param  list<Signer>  $signers
     *
     * @throws UnsupportedFeature
     */
    private function assertSupportedOrder(array $signers): void
    {
        $orders = [];

        foreach ($signers as $signer) {
            if ($signer->order !== null) {
                $orders[] = $signer->order;
            }
        }

        if ($orders !== [] && (count($orders) !== count($signers) || count(array_unique($orders)) !== count($orders))) {
            throw $this->unsupported('Give every signer a different order, or none.', 'partial_signing_order');
        }
    }

    /**
     * @return array<string, string> a message by field
     */
    private function signerErrors(Signer $signer): array
    {
        $errors = [];
        $name = trim((string) $signer->name);
        $email = trim((string) $signer->email);
        $phone = trim((string) $signer->phone);

        if ($email !== '' && str_contains((string) strstr($email, '@', true), '+')) {
            $errors['email'] = 'Autentique refuses an address with a "+".';
        }

        // Without a channel, an email is invited by email and a name alone gets a link.
        $channel = $signer->channel ?? ($email !== '' ? DeliveryChannel::Email : DeliveryChannel::Link);

        if ($channel === DeliveryChannel::Email && $email === '') {
            $errors['email'] = 'Delivery by email needs an email.';
        }

        if ($signer->channel === null && $email === '' && $phone !== '') {
            $errors['channel'] = 'A phone without an email needs DeliveryChannel::WhatsApp or DeliveryChannel::Sms.';
        } elseif ($channel === DeliveryChannel::Link) {
            if ($name === '') {
                $errors['name'] = 'A signer by link needs a name.';
            }

            if ($email !== '' || $phone !== '') {
                $errors['channel'] = 'A signer by link takes no email or phone.';
            }
        }

        // The provider sends the message to this number, so nothing is guessed or cleaned up beyond the spaces around it.
        if ($channel === DeliveryChannel::WhatsApp || $channel === DeliveryChannel::Sms) {
            if (preg_match('/^\+[1-9]\d{7,14}$/D', $phone) !== 1) {
                $errors['phone'] = 'Delivery by WhatsApp or SMS needs a phone in E.164 format, such as +5511900000000.';
            }

            if ($email !== '') {
                $errors['channel'] = 'A signer by WhatsApp or SMS takes no email.';
            }
        }

        // A CPF without digits would be dropped, and with it what the application asked for.
        if (trim((string) $signer->cpf) !== '' && preg_match('/\d/', (string) $signer->cpf) !== 1) {
            $errors['cpf'] = 'The CPF has no digits.';
        }

        if ($signer->order !== null && $signer->order < 1) {
            $errors['order'] = 'The order starts at 1.';
        }

        return $errors;
    }

    private function unsupported(string $message, string $feature): UnsupportedFeature
    {
        return new UnsupportedFeature($message, $feature, $this->connection);
    }
}
