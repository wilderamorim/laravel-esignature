<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use Closure;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\ESignatureException;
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
        $this->failBeforeSending();

        Event::dispatch(new SubmissionStarted($submission));

        $this->send($request, $submission);

        $completed = $this->completed($submission, $this->fake->store($request, $this->newReference()));

        Event::dispatch(new SubmissionStepCompleted($completed));

        return $completed;
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        $this->validate($request);

        $this->ensureSameRequest($submission, $request);

        if ($submission->remoteId === null) {
            throw new UnknownOutcome(
                'The submission has no remote id. Check the candidates and confirm with withRemoteId().',
                $submission,
                (new FakeCandidates($this->fake, $submission, $request))->among($this->fake->documentsOf($this->connection)),
                $this->connection,
            );
        }

        $completed = $this->completed($submission, $this->remoteOf($submission, $submission->remoteId));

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

    /** A real driver finds these out before it sends anything. */
    private function failBeforeSending(): void
    {
        [$exception] = $this->fake->nextOutcome();

        if ($exception instanceof InvalidConfiguration || $exception instanceof UnsupportedFeature) {
            $this->fake->clearNextOutcome();

            throw $exception;
        }
    }

    /** Sends the request, and fails as the test asked. */
    private function send(SignatureRequest $request, Submission $submission): void
    {
        // Read after the event, so that a listener that fails leaves the outcome for a request that is sent.
        [$exception, $unknownCreates] = $this->fake->nextOutcome();
        $this->fake->clearNextOutcome();
        $this->fake->recordSubmission($request, $this->connection);

        if ($unknownCreates !== null) {
            $this->loseAnswer($request, $submission, $unknownCreates);
        }

        if ($exception !== null) {
            $this->fail($exception, $submission);
        }
    }

    private function loseAnswer(SignatureRequest $request, Submission $submission, bool $created): never
    {
        if ($created) {
            $this->fake->store($request, $this->newReference());
        }

        throw new UnknownOutcome('The provider did not answer: the request may have been created.', $submission);
    }

    private function fail(ESignatureException $exception, Submission $submission): never
    {
        if ($exception instanceof UnknownOutcome) {
            // With the submission that was sent, not the one the test made up.
            throw new UnknownOutcome($exception->getMessage(), $submission, $exception->candidates);
        }

        if ($this->isRefusal($exception)) {
            Event::dispatch(new SubmissionRejected($submission));
        }

        throw $exception;
    }

    private function isRefusal(ESignatureException $exception): bool
    {
        return $exception instanceof ProviderRejected || $exception instanceof InvalidRequest
            || $exception instanceof PlanOrPermission || $exception instanceof RateLimited;
    }

    private function ensureSameRequest(Submission $submission, SignatureRequest $request): void
    {
        if ($request->title !== $submission->title || $this->hashes($request) !== $submission->documentHashes) {
            throw new InvalidRequest(
                'The request is not the one of the submission.',
                ['request' => ['The title or the documents changed.']],
                $this->connection,
            );
        }
    }

    private function remoteOf(Submission $submission, string $remoteId): RemoteRequest
    {
        $remote = $this->find(new RequestReference($this->connection, $remoteId));

        if ($remote->title !== $submission->title) {
            throw new InvalidRequest(
                'The remote id belongs to another request.',
                ['remote_id' => ['Its title is not the one of the submission.']],
                $this->connection,
            );
        }

        return $remote;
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
}
