<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\Requests\CreateDocument;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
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
final class AutentiqueDriver implements Driver
{
    private const ENDPOINT = 'https://api.autentique.com.br/v2/graphql';

    private const MAX_FILE_BYTES = 5 * 1024 * 1024;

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
        $client = new Client($this->connector(), new ErrorMapper($this->connection));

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

        $remote = (new ResponseMapper)->map($document, $this->connection);
        $completed = new Submission(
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

        Event::dispatch(new SubmissionStepCompleted($completed));

        return $completed;
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        throw $this->notYet('resume');
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        throw $this->notYet('find');
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        throw $this->notYet('download');
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['connection' => $this->connection, 'config' => '********'];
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

    private function notYet(string $operation): UnsupportedFeature
    {
        return new UnsupportedFeature(
            "The Autentique driver does not support {$operation}() yet.",
            $operation,
            $this->connection,
        );
    }
}
