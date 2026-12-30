<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use Closure;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * The driver of every connection after ESignature::fake(). It behaves like a provider that creates and sends in one
 * step, and keeps its documents in the ESignatureFake.
 */
final class FakeDriver implements Driver
{
    /** The seconds of clock difference that resume() tolerates, as in the configuration of Autentique. */
    private const RECONCILE_SKEW = 300;

    /**
     * @phpstan-param  Closure(SignatureRequest): void  $validator
     *
     * @internal the ESignatureFake makes the drivers
     */
    public function __construct(
        private readonly ESignatureFake $fake,
        private readonly string $connection,
        private readonly Closure $validator,
    ) {}

    public function connection(): string
    {
        return $this->connection;
    }

    public function validate(SignatureRequest $request): void
    {
        ($this->validator)($request);
    }

    public function submit(SignatureRequest $request): Submission
    {
        $this->validate($request);

        $submission = new Submission(
            (string) Str::ulid(),
            $this->connection,
            $request->title,
            $this->hashes($request),
            Date::now()->toDateTimeImmutable(),
        );
        [$exception] = $this->fake->nextOutcome();

        // A real driver finds these out before it sends anything.
        if ($exception instanceof InvalidConfiguration || $exception instanceof UnsupportedFeature) {
            $this->fake->clearNextOutcome();

            throw $exception;
        }

        Event::dispatch(new SubmissionStarted($submission));

        // Read after the event, so that a listener that fails leaves the outcome for a request that is sent.
        [$exception, $unknownCreates] = $this->fake->nextOutcome();
        $this->fake->clearNextOutcome();
        $this->fake->recordSubmission($request, $this->connection);

        if ($unknownCreates !== null) {
            if ($unknownCreates) {
                $this->fake->store($request, $this->newReference());
            }

            throw new UnknownOutcome('The provider did not answer: the request may have been created.', $submission);
        }

        if ($exception instanceof UnknownOutcome) {
            // With the submission that was sent, not the one the test made up.
            throw new UnknownOutcome($exception->getMessage(), $submission, $exception->candidates);
        }

        if ($exception !== null) {
            if ($exception instanceof ProviderRejected || $exception instanceof InvalidRequest
                || $exception instanceof PlanOrPermission || $exception instanceof RateLimited) {
                Event::dispatch(new SubmissionRejected($submission));
            }

            throw $exception;
        }

        $completed = $this->completed($submission, $this->fake->store($request, $this->newReference()));

        Event::dispatch(new SubmissionStepCompleted($completed));

        return $completed;
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        $this->validate($request);

        if ($request->title !== $submission->title || $this->hashes($request) !== $submission->documentHashes) {
            throw new InvalidRequest(
                'The request is not the one of the submission.',
                ['request' => ['The title or the documents changed.']],
                $this->connection,
            );
        }

        if ($submission->remoteId === null) {
            throw new UnknownOutcome(
                'The submission has no remote id. Check the candidates and confirm with withRemoteId().',
                $submission,
                $this->candidates($submission, $request),
                $this->connection,
            );
        }

        $remote = $this->find(new RequestReference($this->connection, $submission->remoteId));

        if ($remote->title !== $submission->title) {
            throw new InvalidRequest(
                'The remote id belongs to another request.',
                ['remote_id' => ['Its title is not the one of the submission.']],
                $this->connection,
            );
        }

        $completed = $this->completed($submission, $remote);

        if (! $submission->completed) {
            Event::dispatch(new SubmissionStepCompleted($completed));
        }

        return $completed;
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        // The id is looked up in this connection, as a provider looks it up in the account of the token.
        return $this->fake->document(new RequestReference($this->connection, $reference->id));
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        $remote = $this->find($reference);

        if ($artifact === Artifact::Signed && $remote->signedCount === 0) {
            throw new ArtifactNotAvailable('Nobody has signed yet.', $artifact, $this->connection);
        }

        // Never the bytes that were sent: a provider rewrites the file.
        return "%PDF-1.7\n% ESignature fake, {$artifact->value} file of {$reference->id}\n%%EOF\n";
    }

    private function newReference(): RequestReference
    {
        return new RequestReference($this->connection, 'fake-'.Str::lower((string) Str::ulid()));
    }

    private function completed(Submission $submission, RemoteRequest $remote): Submission
    {
        return new Submission(
            $submission->id,
            $submission->connection,
            $submission->title,
            $submission->documentHashes,
            $submission->startedAt,
            $remote->reference->id,
            'create',
            true,
            $remote,
        );
    }

    /**
     * @return list<string>
     */
    private function hashes(SignatureRequest $request): array
    {
        return array_map(static fn (Document $document): string => hash('sha256', $document->contents()), $request->documents);
    }

    /**
     * The documents that may be the one of a submission without answer: same title, made after it started, with the
     * same number of signers, the same emails and, among the ones without an email, the same names by channel.
     *
     * @return list<RequestReference>
     */
    private function candidates(Submission $submission, SignatureRequest $request): array
    {
        $earliest = $submission->startedAt->getTimestamp() - self::RECONCILE_SKEW;
        $emails = $this->normalized(array_map(fn (Signer $signer): ?string => $this->fake->signsByPhone($signer) ? null : $signer->email, $request->signers));
        $named = $this->identities($request->signers, $request->signers);
        $candidates = [];

        foreach ($this->fake->documentsOf($this->connection) as $document) {
            if ($document->title === $submission->title
                && $document->createdAt?->getTimestamp() >= $earliest
                && $document->signerCount === count($request->signers)
                && $this->normalized(array_map(static fn (SignerState $state): ?string => $state->email, $document->signers)) === $emails
                && $this->identities($document->signers, $this->fake->requestOf($document->reference)->signers) === $named) {
                $candidates[] = $document->reference;
            }
        }

        return $candidates;
    }

    /**
     * The signers without an email, which are compared by name: the ones by link, and the ones by WhatsApp or SMS
     * together with their channel.
     *
     * @param  list<Signer|SignerState>  $named  whose names are read, in the order of $sent
     * @param  list<Signer>  $sent  which say how each one is reached
     * @return list<string>
     */
    private function identities(array $named, array $sent): array
    {
        $identities = [];

        foreach ($sent as $position => $signer) {
            $by = match (true) {
                $this->fake->signsByPhone($signer) => $signer->channel?->value,
                $this->fake->signsByLink($signer) => 'link',
                default => null,
            };

            if ($by !== null) {
                $identities[] = $by.':'.trim((string) $named[$position]->name);
            }
        }

        sort($identities);

        return $identities;
    }

    /**
     * @param  list<?string>  $emails
     * @return list<string> without the empty ones, in one case and order
     */
    private function normalized(array $emails): array
    {
        $emails = array_map(Str::lower(...), array_values(array_filter($emails)));
        sort($emails);

        return $emails;
    }
}
