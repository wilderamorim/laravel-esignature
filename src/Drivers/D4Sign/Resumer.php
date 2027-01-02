<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\ListSafe;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PartialSubmission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use SensitiveParameter;

/**
 * Continues a submission from the state that D4Sign reports, never from the last step. It never uploads a file and
 * never removes a signer that is not in the request.
 *
 * @internal
 */
final readonly class Resumer
{
    /** A safe is read up to this many pages. */
    private const MAX_PAGES = 10;

    public function __construct(
        private string $connection,
        private D4SignSettings $settings,
        private Client $client,
        private Submitter $submitter,
    ) {}

    /**
     * @param  SignatureRequest  $request  already validated
     * @param  string  $contents  of its document
     */
    public function resume(
        Submission $submission,
        SignatureRequest $request,
        #[SensitiveParameter]
        string $contents,
    ): Submission {
        // This compares the request with what was sent, never with what the provider stores.
        if ($request->title !== $submission->title || [hash('sha256', $contents)] !== $submission->documentHashes) {
            throw $this->otherRequest('request', 'The title or the documents changed.');
        }

        if ($submission->remoteId === null) {
            throw $this->unanswered($submission, $request);
        }

        $document = $this->client->document(new RequestReference($this->connection, $submission->remoteId));

        if (($document['nameDoc'] ?? null) !== (new PayloadBuilder)->documentName($submission->title)) {
            throw $this->otherRequest('remote_id', 'The name of the document is not the title of the submission.');
        }

        return $this->continue($submission, $request, $document);
    }

    /**
     * @param  array<mixed>  $document
     */
    private function continue(
        Submission $submission,
        SignatureRequest $request,
        #[SensitiveParameter]
        array $document,
    ): Submission {
        $rows = is_array($document['list'] ?? null) ? array_values(array_filter($document['list'], is_array(...))) : [];

        return match (DocumentStatus::of($document['statusId'] ?? null)) {
            Status::Processing, Status::Draft => $this->finish($submission, $request, $rows),
            Status::Pending, Status::Completed => $this->submitter->conclude($submission, $this->repeated($request, $rows)),
            Status::Canceled => throw new ProviderRejected(
                'The document was cancelled at D4Sign: there is nothing to resume.',
                null,
                ['canceled'],
                $this->connection,
            ),
            default => throw $this->partial($submission, 'The state of the document does not allow resuming.'),
        };
    }

    /**
     * For a document that was not sent.
     *
     * @param  list<array<mixed>>  $rows
     */
    private function finish(
        Submission $submission,
        SignatureRequest $request,
        #[SensitiveParameter]
        array $rows,
    ): Submission {
        $missing = [];

        foreach ($request->signers as $signer) {
            $lines = $this->linesOf($signer, $rows);

            // What D4Sign does with one email in two roles is not known.
            if ($this->withAct($signer, $lines) !== $lines) {
                throw $this->partial($submission, 'A signer is on the document with another role. Check it in the panel.');
            }

            if ($lines === []) {
                $missing[] = $signer;
            }
        }

        return $this->submitter->complete($submission, $request, $missing, $this->repeated($request, $rows));
    }

    /**
     * The lines that repeat a signer of the request with the same role. One stays: a signed one, or the first.
     *
     * @param  list<array<mixed>>  $rows
     * @return array<mixed> the email and key of each line to remove
     *
     * @phpstan-return list<array{string, string}>
     */
    private function repeated(SignatureRequest $request, #[SensitiveParameter] array $rows): array
    {
        $repeated = [];

        foreach ($request->signers as $signer) {
            $lines = $this->withAct($signer, $this->linesOf($signer, $rows));
            $pending = array_values(array_filter($lines, fn (array $line): bool => ! $this->signed($line)));
            $extra = count($pending) === count($lines) ? array_slice($pending, 1) : $pending;

            foreach ($extra as $line) {
                if (is_string($line['key_signer'] ?? null)) {
                    $repeated[] = [(string) $signer->email, $line['key_signer']];
                }
            }
        }

        return $repeated;
    }

    /**
     * @param  list<array<mixed>>  $rows
     * @return list<array<mixed>>
     */
    private function linesOf(#[SensitiveParameter] Signer $signer, #[SensitiveParameter] array $rows): array
    {
        $email = strtolower((string) $signer->email);

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => is_string($row['email'] ?? null) && strtolower($row['email']) === $email,
        ));
    }

    /**
     * @param  list<array<mixed>>  $lines
     * @return list<array<mixed>>
     */
    private function withAct(#[SensitiveParameter] Signer $signer, #[SensitiveParameter] array $lines): array
    {
        $act = (new PayloadBuilder)->act($signer->role);

        return array_values(array_filter(
            $lines,
            static fn (array $line): bool => in_array($line['type'] ?? null, [$act, (int) $act], true),
        ));
    }

    /**
     * @param  array<mixed>  $line
     */
    private function signed(#[SensitiveParameter] array $line): bool
    {
        return in_array($line['signed'] ?? null, ['1', 1], true);
    }

    private function unanswered(Submission $submission, SignatureRequest $request): UnknownOutcome
    {
        $options = $request->options instanceof D4SignOptions ? $request->options : new D4SignOptions;
        $safe = $options->safe ?? $this->settings->safe();
        $documents = [];
        $page = 1;

        do {
            [$listed, $pages] = $this->client->safePage(new ListSafe($safe, $page));
            $documents = [...$documents, ...$listed];
        } while (++$page <= min($pages, self::MAX_PAGES));

        $cut = $pages > self::MAX_PAGES ? ' Only the first '.self::MAX_PAGES.' pages of the safe were read.' : '';

        return new UnknownOutcome(
            'The submission has no remote id. Check the candidates and confirm with withRemoteId().'.$cut,
            $submission,
            (new Reconciler)->candidates(
                $documents,
                (new PayloadBuilder)->documentName($submission->title),
                $this->connection,
            ),
            $this->connection,
        );
    }

    private function otherRequest(string $field, string $reason): InvalidRequest
    {
        return new InvalidRequest('The request is not the one of the submission.', [$field => [$reason]], $this->connection);
    }

    private function partial(Submission $submission, string $message): PartialSubmission
    {
        return new PartialSubmission($message, $submission, 'unknown', null, $this->connection);
    }
}
