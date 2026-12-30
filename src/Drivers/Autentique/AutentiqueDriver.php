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
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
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
use SensitiveParameterValue;

/**
 * Autentique, which creates and sends a document in one call.
 *
 * The settings are read when they are needed, so validate() works without a token, as ESignature::fake() requires.
 */
final class AutentiqueDriver implements Driver, ReceivesWebhooks
{
    private const ENDPOINT = 'https://api.autentique.com.br/v2/graphql';

    private const MAX_FILE_BYTES = 5 * 1024 * 1024;

    private const RECONCILE_SKEW = 300;

    private const HTTPS_ADDRESS = '~^https://[^\s/?#]+[^\s\x00-\x1F]*$~Di';

    /** A wrapper that no dump opens: the settings hold the token and the webhook secrets. */
    private readonly SensitiveParameterValue $config;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $connection,
        #[SensitiveParameter]
        array $config,
    ) {
        $this->config = new SensitiveParameterValue($config);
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
        $sandbox = $this->sandbox();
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

        // This compares the request with what was sent, never with what the provider stores.
        if ($request->title !== $submission->title || [hash('sha256', $contents)] !== $submission->documentHashes) {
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

        // Always asked, also for a completed submission: withRemoteId() may have changed the id.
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
        // The id is looked up in the account of this connection, whatever connection the reference names.
        $reference = new RequestReference($this->connection, $reference->id);

        return (new ResponseMapper)->map($this->client()->document($reference), $this->connection);
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        $limit = $this->setting('max_download_bytes');

        if ($limit === null || $limit === '') {
            $limit = 20 * 1024 * 1024;
        }

        if ((! is_int($limit) && ! is_string($limit))
            || filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw $this->invalid('max_download_bytes', 'It has to be a positive integer.');
        }

        // The address comes from this query and from nowhere else.
        $files = $this->find($reference)->raw['files'] ?? null;
        $url = is_array($files) ? $files[$artifact->value] ?? null : null;

        if ($url === null || $url === '') {
            throw new ArtifactNotAvailable('The file is not available.', $artifact, $this->connection);
        }

        if (! is_string($url) || preg_match(self::HTTPS_ADDRESS, $url) !== 1) {
            throw new ProviderUnavailable('Autentique gave a file address that is not https.', null, $this->connection);
        }

        return $this->client()->download(
            new DownloadFile($url, $this->positive('timeout', 60), $this->positive('connect_timeout', 10)),
            $artifact,
            (int) $limit,
        );
    }

    public function handleWebhook(Request $request): WebhookResult
    {
        $webhook = $this->setting('webhook');
        $secrets = is_array($webhook) ? $webhook['secrets'] ?? null : null;

        return (new WebhookHandler($this->connection, $secrets))->handle($request);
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
        return new Client($this->connector(), new ErrorMapper($this->connection));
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
     * @return list<RequestReference>
     */
    private function candidates(Submission $submission, SignatureRequest $request): array
    {
        $skew = $this->setting('reconcile_skew') ?? self::RECONCILE_SKEW;

        if (! is_numeric($skew) || $skew < 0) {
            throw $this->invalid('reconcile_skew', 'It has to be zero or a positive number.');
        }

        $options = $request->options instanceof AutentiqueOptions ? $request->options : new AutentiqueOptions;
        $listed = $this->client()->search(new SearchDocuments($submission->title, $options->folderId, $this->sandbox()));
        $mapper = new ResponseMapper;

        return (new Reconciler)->candidates(
            array_map(fn (array $document): RemoteRequest => $mapper->map($document, $this->connection), $listed),
            $submission,
            $request,
            (int) $skew,
        );
    }

    private function check(SignatureRequest $request): string
    {
        return (new RequestValidator($this->connection))->validate($request, $this->maxFileBytes());
    }

    /** With no default: a document created without the sandbox is real and may be billed. */
    private function sandbox(): bool
    {
        $value = $this->setting('sandbox');

        // filter_var() reads null and "" as false, which here would mean a real document.
        $sandbox = $value === null || (is_string($value) && trim($value) === '')
            ? null
            : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $sandbox ?? throw $this->invalid('sandbox', 'Set it to true or false.');
    }

    private function connector(): AutentiqueConnector
    {
        $endpoint = $this->setting('endpoint') ?? self::ENDPOINT;

        if (! is_string($endpoint) || preg_match('~^https://[^\s/?#]+~i', $endpoint) !== 1) {
            throw $this->invalid('endpoint', 'It has to be an https address.');
        }

        $token = $this->setting('token');

        // A line break would be refused by the HTTP client only when sending, with the token in its message.
        if (! is_string($token) || preg_match('/^[^\s\x00-\x1F\x7F]+$/D', $token) !== 1) {
            throw $this->invalid('token', 'It is missing or has spaces or line breaks.');
        }

        return new AutentiqueConnector(
            $endpoint,
            $token,
            $this->positive('timeout', 60),
            $this->positive('connect_timeout', 10),
        );
    }

    private function maxFileBytes(): int
    {
        return (int) $this->positive('max_file_bytes', self::MAX_FILE_BYTES);
    }

    private function positive(string $key, int $default): float
    {
        $value = $this->setting($key) ?? $default;

        return is_numeric($value) && $value > 0
            ? (float) $value
            : throw $this->invalid($key, 'It has to be a positive number.');
    }

    private function setting(string $key): mixed
    {
        /** @var array<string, mixed> $config */
        $config = $this->config->getValue();

        return $config[$key] ?? null;
    }

    /** The message never shows the value of a setting. */
    private function invalid(string $key, string $reason): InvalidConfiguration
    {
        return new InvalidConfiguration("The \"{$key}\" of the Autentique connection is not valid. {$reason}", $this->connection);
    }
}
