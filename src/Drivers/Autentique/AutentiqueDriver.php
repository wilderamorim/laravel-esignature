<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Data\WebhookResult;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\DownloadFile;
use ElePHPant\ESignature\Drivers\Autentique\Requests\SearchDocuments;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use JsonException;
use SensitiveParameter;

/**
 * Autentique, which creates and sends a document in one call.
 *
 * The settings are read when they are needed, so validate() works without a token, as ESignature::fake() requires.
 */
final class AutentiqueDriver implements Driver, ReceivesWebhooks
{
    private const HTTPS_ADDRESS = '~^https://[^\s/?#]+[^\s\x00-\x1F]*$~Di';

    private readonly AutentiqueSettings $settings;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $connection,
        #[SensitiveParameter]
        array $config,
    ) {
        $this->settings = new AutentiqueSettings($connection, $config);
    }

    public function connection(): string
    {
        return $this->connection;
    }

    public function validate(SignatureRequest $request): void
    {
        $this->check($request);
    }

    public function submit(SignatureRequest $request): Submission
    {
        $contents = $this->check($request);

        // Everything that can fail without sending fails here, before the application is told that it started.
        $sandbox = $this->settings->sandbox();
        $client = $this->client();

        try {
            $create = new CreateDocument(
                (new PayloadBuilder)->variables($request, $sandbox),
                $contents,
                $request->documents[0]->name(),
            );
        } catch (JsonException) {
            throw new InvalidRequest(
                'The request has a text that is not valid UTF-8.',
                ['request' => ['A text is not valid UTF-8.']],
                $this->connection,
            );
        }

        $submission = new Submission(
            (string) Str::ulid(),
            $this->connection,
            $request->title,
            [hash('sha256', $contents)],
            Date::now()->toDateTimeImmutable(),
        );

        Event::dispatch(new SubmissionStarted($submission));

        try {
            $document = $client->createDocument($create, $submission);
        } catch (InvalidRequest|PlanOrPermission|ProviderRejected|RateLimited $exception) {
            Event::dispatch(new SubmissionRejected($submission));

            throw $exception;
        }

        $completed = $this->completed($submission, (new ResponseMapper)->map($document, $this->connection));

        Event::dispatch(new SubmissionStepCompleted($completed));

        return $completed;
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        $contents = $this->check($request);

        $this->ensureSameRequest($submission, $request, $contents);

        if ($submission->remoteId === null) {
            throw new UnknownOutcome(
                'The submission has no remote id. Check the candidates and confirm with withRemoteId().',
                $submission,
                $this->candidates($submission, $request),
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
        // The id is looked up in the account of this connection, whatever connection the reference names.
        $reference = new RequestReference($this->connection, $reference->id);

        return (new ResponseMapper)->map($this->client()->document($reference), $this->connection);
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        // Validated before anything is asked.
        $limit = $this->settings->maxDownloadBytes();
        $url = $this->fileAddress($reference, $artifact);

        return $this->client()->download(
            new DownloadFile($url, $this->settings->timeout(), $this->settings->connectTimeout()),
            $artifact,
            $limit,
        );
    }

    public function handleWebhook(Request $request): WebhookResult
    {
        return (new WebhookHandler($this->connection, $this->settings->webhookSecrets()))->handle($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['connection' => $this->connection, 'config' => '********'];
    }

    private function client(): Client
    {
        return new Client($this->settings->connector(), new ErrorMapper($this->connection));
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

    /** This compares the request with what was sent, never with what the provider stores. */
    private function ensureSameRequest(
        Submission $submission,
        SignatureRequest $request,
        #[SensitiveParameter]
        string $contents,
    ): void {
        if ($request->title !== $submission->title || [hash('sha256', $contents)] !== $submission->documentHashes) {
            throw new InvalidRequest(
                'The request is not the one of the submission.',
                ['request' => ['The title or the documents changed.']],
                $this->connection,
            );
        }
    }

    /** Always asked, also for a completed submission: withRemoteId() may have changed the id. */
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

    /** The address of the file comes from the query of the document and from nowhere else. */
    private function fileAddress(RequestReference $reference, Artifact $artifact): string
    {
        $url = $this->listedAddress($this->find($reference), $artifact);

        if ($url === null || $url === '') {
            throw new ArtifactNotAvailable('The file is not available.', $artifact, $this->connection);
        }

        if (! is_string($url) || preg_match(self::HTTPS_ADDRESS, $url) !== 1) {
            throw new ProviderUnavailable('Autentique gave a file address that is not https.', null, $this->connection);
        }

        return $url;
    }

    private function listedAddress(RemoteRequest $remote, Artifact $artifact): mixed
    {
        $files = $remote->raw['files'] ?? null;

        return is_array($files) ? $files[$artifact->value] ?? null : null;
    }

    /**
     * @return list<RequestReference>
     */
    private function candidates(Submission $submission, SignatureRequest $request): array
    {
        $skew = $this->settings->reconcileSkew();

        $options = $request->options instanceof AutentiqueOptions ? $request->options : new AutentiqueOptions;
        $listed = $this->client()->search(new SearchDocuments($submission->title, $options->folderId, $this->settings->sandbox()));
        $mapper = new ResponseMapper;

        return (new Reconciler)->candidates(
            array_map(fn (array $document): RemoteRequest => $mapper->map($document, $this->connection), $listed),
            $submission,
            $request,
            $skew,
        );
    }

    private function check(SignatureRequest $request): string
    {
        return (new RequestValidator($this->connection))->validate($request, $this->settings->maxFileBytes());
    }
}
