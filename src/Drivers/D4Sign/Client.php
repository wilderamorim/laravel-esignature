<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\AddSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\ListSafe;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\SendToSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\UploadDocument;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Transport\ResponseReader;
use Saloon\Http\Request;
use Saloon\Http\Response;
use SensitiveParameter;

/**
 * The only place that sends a request. Each one is sent once. A failure is translated by the ErrorMapper:
 * ProviderUnavailable on a write means that it may have happened.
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
     * @return array<mixed> the document, with a non-empty string "uuidDoc" and a "list" that is a list or nothing
     *
     * @throws ESignatureException
     */
    public function document(RequestReference $reference): array
    {
        // Other characters could change the address, which carries the keys.
        if (preg_match('/^[A-Za-z0-9-]+$/D', $reference->id) !== 1) {
            throw new RequestNotFound('D4Sign does not know this document.', $reference);
        }

        [$status, $body] = $this->exchange(new GetDocument($reference->id));
        $document = is_array($body) ? $body[0] ?? null : null;

        if ($status === 200 && is_array($document) && $this->isDocument($document)) {
            return $document;
        }

        throw $this->errors->unread($status, $body, $reference);
    }

    /**
     * @return string the id of the new document
     *
     * @throws ESignatureException
     */
    public function upload(#[SensitiveParameter] UploadDocument $request): string
    {
        [$status, $body] = $this->exchange($request);
        $id = is_array($body) ? $body['uuid'] ?? null : null;

        // The id goes in the path of the next calls.
        if ($status === 200 && is_string($id) && preg_match('/^[A-Za-z0-9-]+$/D', $id) === 1) {
            return $id;
        }

        throw $this->errors->unread($status, $body);
    }

    /**
     * A write whose answer is only a message.
     *
     * @throws ESignatureException
     */
    public function confirm(#[SensitiveParameter] Request $request): void
    {
        [$status, $body] = $this->exchange($request);

        $this->assertAccepted($status, $body);
    }

    /**
     * A document that was already sent counts as sent.
     *
     * @throws ESignatureException
     */
    public function send(#[SensitiveParameter] SendToSigners $request): void
    {
        [$status, $body] = $this->exchange($request);

        if ($status !== 400 || ! (new ErrorBody($body))->mentions('already in the signature phase')) {
            $this->assertAccepted($status, $body);
        }
    }

    /**
     * Every signer needs its own created line: D4Sign answers 200 also when it leaves some out.
     *
     * @param  list<string>  $emails  the ones that were sent
     *
     * @throws ESignatureException
     */
    public function addSigners(#[SensitiveParameter] AddSigners $request, #[SensitiveParameter] array $emails): void
    {
        [$status, $body] = $this->exchange($request);
        $rows = is_array($body) ? $body['message'] ?? null : null;

        if ($status !== 200 || ! is_array($rows)) {
            throw $this->errors->unread($status, $body);
        }

        $created = $this->createdEmails($rows);

        if (count($created) < count($rows) || array_diff(array_map(strtolower(...), $emails), $created) !== []) {
            throw new ProviderRejected('D4Sign did not add every signer.', $status, [], $this->errors->connection);
        }
    }

    /**
     * @return array<mixed> the documents of the page and the number of pages
     *
     * @phpstan-return array{list<array<mixed>>, int}
     *
     * @throws ESignatureException
     */
    public function safePage(ListSafe $request): array
    {
        [$status, $body] = $this->exchange($request);
        $items = $status === 200 && is_array($body) && array_is_list($body) ? array_filter($body, is_array(...)) : [];
        // The item without an id says how many pages there are. Without it, this is not a list of the safe.
        $pages = array_column($items, 'total_pages')[0] ?? null;

        if (! is_numeric($pages)) {
            throw $this->errors->unread($status, $body);
        }

        return [
            array_values(array_filter($items, static fn (array $item): bool => isset($item['uuidDoc']))),
            (int) $pages,
        ];
    }

    /**
     * Sends the request once.
     *
     * @return array<mixed> the status and the decoded body
     *
     * @phpstan-return array{int, mixed}
     *
     * @throws ESignatureException ProviderUnavailable without an answer
     */
    private function exchange(#[SensitiveParameter] Request $request): array
    {
        $reader = new ResponseReader('D4Sign', $this->errors->connection);
        [$status, $contents] = $reader->read(fn (): Response => $this->connector->send($request));

        return [$status, json_decode($contents, true)];
    }

    private function assertAccepted(int $status, #[SensitiveParameter] mixed $body): void
    {
        $fields = is_array($body) ? $body : [];

        if ($status !== 200 || ! isset($fields['message']) || isset($fields['error']) || isset($fields['Error'])) {
            throw $this->errors->unread($status, $body);
        }
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<string> the email of each line that was created, in lower case
     */
    private function createdEmails(#[SensitiveParameter] array $rows): array
    {
        $emails = [];

        foreach ($rows as $row) {
            if (is_array($row) && $this->isCreated($row)) {
                $emails[] = strtolower($row['email']);
            }
        }

        return $emails;
    }

    /**
     * @param  array<mixed>  $row
     *
     * @phpstan-assert-if-true array{email: string} $row
     */
    private function isCreated(#[SensitiveParameter] array $row): bool
    {
        return ($row['status'] ?? null) === 'created'
            && in_array($row['success'] ?? null, ['1', 1], true)
            && is_string($row['email'] ?? null);
    }

    /**
     * A "list" that is a single object would turn its parts into signers, and resume() would add them all again.
     *
     * @param  array<mixed>  $document
     */
    private function isDocument(array $document): bool
    {
        $list = $document['list'] ?? [];

        return is_string($document['uuidDoc'] ?? null) && $document['uuidDoc'] !== ''
            && is_array($list) && array_is_list($list);
    }
}
