<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\D4Sign;

use DateTimeImmutable;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\AddSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\ListSafe;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\RegisterWebhook;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\RemoveSigner;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\SendToSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\UploadDocument;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Support\Facades\Event;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * A synthetic D4Sign: it answers each call as the sandbox did and writes calls and events in one log.
 */
final class D4SignApi
{
    public const TOKEN = 'live_synthetic-token-api';

    public const CRYPT = 'live_synthetic-crypt-key';

    public const SECRET = 'synthetic-webhook-secret';

    public const ID = '00000000-0000-4000-8000-000000000001';

    public const SAFE = '00000000-0000-4000-8000-0000000000aa';

    public const PDF = '%PDF-1.7 synthetic-contents';

    public const TITLE = 'Service agreement 2030-017';

    /** @var list<string> */
    public array $log = [];

    /** @var list<PendingRequest> */
    public array $requests = [];

    /** @var list<Submission> */
    public array $events = [];

    /** @var array<class-string, MockResponse|list<MockResponse>> */
    private array $answers = [];

    public static function fake(): self
    {
        $api = new self;
        config()->set('esignature.connections.d4sign.token_api', self::TOKEN);
        config()->set('esignature.connections.d4sign.crypt_key', self::CRYPT);
        config()->set('esignature.connections.d4sign.sandbox', true);
        config()->set('esignature.connections.d4sign.safe', self::SAFE);
        $api->record();
        $api->mock();

        return $api;
    }

    /** @param array<string, mixed> $config */
    public static function driver(array $config = []): Driver
    {
        return ESignature::build($config + (array) config('esignature.connections.d4sign'), 'tenant');
    }

    public static function request(string $title = self::TITLE): SignatureRequest
    {
        return SignatureRequest::make($title)
            ->document(Document::fromContents(self::PDF, 'local-name.pdf'))
            ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'))
            ->signer(new Signer(email: 'bob@example.com'));
    }

    public static function submission(?string $remoteId = self::ID, bool $completed = false): Submission
    {
        return new Submission(
            '01JG00000000000000000000AA',
            'tenant',
            self::TITLE,
            [hash('sha256', self::PDF)],
            new DateTimeImmutable('2030-01-02 03:04:05'),
            $remoteId,
            'upload',
            $completed,
        );
    }

    /**
     * @param  list<string>  $emails
     * @return list<array<string, string>>
     */
    public static function rows(array $emails = ['ann@example.com', 'bob@example.com']): array
    {
        return array_map(static fn (string $email): array => [
            'key_signer' => "key-{$email}",
            'email' => $email,
            'status' => 'created',
            'success' => '1',
        ], $emails);
    }

    /** One answer for every call of this kind, or one after the other. */
    public function answer(string $request, MockResponse ...$answers): self
    {
        /** @var class-string $request */
        $this->answers[$request] = count($answers) === 1 ? $answers[0] : array_values($answers);

        return $this;
    }

    public function fails(string $request, int $status, mixed $body = ''): self
    {
        /** @var array<mixed>|string $body */
        return $this->answer($request, MockResponse::make($body, $status));
    }

    /** @return list<string> the calls, without the events */
    public function calls(): array
    {
        return array_values(array_filter($this->log, static fn (string $entry): bool => ! str_starts_with($entry, 'event:')));
    }

    /** The decoded JSON body of the first call of this kind. */
    public function body(string $request): mixed
    {
        foreach ($this->requests as $pending) {
            if ($pending->getRequest()::class === $request) {
                return json_decode((string) $pending->createPsrRequest()->getBody(), true);
            }
        }

        return null;
    }

    private function record(): void
    {
        Event::listen(
            [SubmissionStarted::class, SubmissionStepCompleted::class, SubmissionRejected::class],
            function (SubmissionStarted|SubmissionStepCompleted|SubmissionRejected $event): void {
                $this->events[] = $event->submission;
                $this->log[] = 'event:'.class_basename($event).':'.$event->submission->lastStep;
            },
        );
    }

    private function mock(): void
    {
        $success = static fn (mixed $message): MockResponse => MockResponse::make(['message' => $message]);
        $this->answers = [
            UploadDocument::class => MockResponse::make(['message' => 'success', 'uuid' => self::ID]),
            RegisterWebhook::class => $success('Webhook successfully registered'),
            AddSigners::class => $success(self::rows()),
            SendToSigners::class => $success('File sent to successfully signing'),
            RemoveSigner::class => $success('E-mail has removed'),
            GetDocument::class => MockResponse::make([Payloads::document(['statusId' => '2', 'list' => null])]),
            ListSafe::class => MockResponse::make([['total_pages' => 1]]),
        ];
        $answers = [];

        foreach (array_keys($this->answers) as $class) {
            $answers[$class] = function (PendingRequest $pending) use ($class): MockResponse {
                $this->requests[] = $pending;
                $this->log[] = class_basename($class);
                $answer = $this->answers[$class];

                if (! is_array($answer)) {
                    return $answer;
                }

                // The last answer stays for the calls that follow.
                if (count($answer) > 1) {
                    $this->answers[$class] = array_slice($answer, 1);
                }

                return $answer[0];
            };
        }

        MockClient::global($answers);
    }
}
