<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\Acme;

use DateTimeImmutable;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * A driver of one step, for an imaginary provider.
 */
final readonly class AcmeDriver implements Driver
{
    public function __construct(private string $connection, private AcmeApi $api) {}

    public function connection(): string
    {
        return $this->connection;
    }

    public function validate(SignatureRequest $request): void
    {
        if ($request->title === '' || $request->documents === [] || $request->signers === []) {
            throw new InvalidRequest('A request needs a title, a document and a signer.', [], $this->connection);
        }
    }

    public function submit(SignatureRequest $request): Submission
    {
        $this->validate($request);

        $submission = new Submission(
            (string) Str::ulid(),
            $this->connection,
            $request->title,
            $this->hashes($request),
            new DateTimeImmutable,
        );
        // The application stores the submission here. If its listener fails, nothing is sent.
        Event::dispatch(new SubmissionStarted($submission));

        try {
            $id = $this->api->create($request->title);
        } catch (AcmeError $error) {
            // No exception of the client is chained: it may hold the token and the signers.
            if ($error->getMessage() === 'refused') {
                Event::dispatch(new SubmissionRejected($submission));

                throw new ProviderRejected('Acme refused the request.', connection: $this->connection);
            }

            if ($error->getMessage() === 'limited') {
                Event::dispatch(new SubmissionRejected($submission));

                throw new RateLimited('Too many requests.', connection: $this->connection);
            }

            // When in doubt, the outcome is unknown.
            throw new UnknownOutcome('Acme did not answer.', $submission);
        }

        $completed = $this->completed($submission, $id);
        Event::dispatch(new SubmissionStepCompleted($completed));

        return $completed;
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        $this->validate($request);

        if ($request->title !== $submission->title || $this->hashes($request) !== $submission->documentHashes) {
            throw new InvalidRequest('The request is not the one of the submission.', [], $this->connection);
        }

        if ($submission->remoteId === null) {
            // Candidates only. The application decides, and confirms with withRemoteId().
            $candidates = array_map(
                fn (string $id): RequestReference => new RequestReference($this->connection, $id),
                $this->api->search($submission->title),
            );

            throw new UnknownOutcome('Confirm the request.', $submission, $candidates);
        }

        if ($this->find(new RequestReference($this->connection, $submission->remoteId))->title !== $submission->title) {
            throw new InvalidRequest('The remote id belongs to another request.', [], $this->connection);
        }

        $completed = $this->completed($submission, $submission->remoteId);

        if (! $submission->completed) {
            Event::dispatch(new SubmissionStepCompleted($completed));
        }

        return $completed;
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        $title = $this->api->title($reference->id)
            ?? throw new RequestNotFound('Acme does not know this request.', $reference);

        return new RemoteRequest($reference, $title, Status::Pending, null, 1, 0, 0, [], null, null);
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        $this->find($reference);

        // Nobody signs in this example.
        return $artifact === Artifact::Original
            ? '%PDF-1.7 from Acme'
            : throw new ArtifactNotAvailable('Nobody has signed yet.', $artifact, $this->connection);
    }

    private function completed(Submission $submission, string $id): Submission
    {
        return new Submission(
            $submission->id,
            $submission->connection,
            $submission->title,
            $submission->documentHashes,
            $submission->startedAt,
            $id,
            'create',
            true,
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
