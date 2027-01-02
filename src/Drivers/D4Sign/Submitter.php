<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use Closure;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\AddSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\RegisterWebhook;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\RemoveSigner;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\SendToSigners;
use ElePHPant\ESignature\Drivers\D4Sign\Requests\UploadDocument;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Sends a document in steps: upload, webhook, signers and send. Each write is sent once. Once the document exists, a
 * failure is always PartialSubmission.
 *
 * @internal
 */
final readonly class Submitter
{
    public function __construct(
        private string $connection,
        private D4SignSettings $settings,
        private Client $client,
        private ErrorMapper $errors,
    ) {}

    /**
     * @param  SignatureRequest  $request  already validated
     * @param  string  $contents  of its document
     */
    public function submit(SignatureRequest $request, #[SensitiveParameter] string $contents): Submission
    {
        // Everything that can fail without sending fails here, before the application is told that it started.
        $this->settings->webhookAddress();
        $this->settings->timezone();
        $upload = $this->uploadOf($request, $contents);

        $submission = new Submission(
            (string) Str::ulid(),
            $this->connection,
            $request->title,
            [hash('sha256', $contents)],
            Date::now()->toDateTimeImmutable(),
        );

        Event::dispatch(new SubmissionStarted($submission));

        $created = $this->advance($submission->withRemoteId($this->create($upload, $submission)), 'upload');
        Event::dispatch(new SubmissionStepCompleted($created));

        return $this->complete($created, $request, $request->signers);
    }

    /**
     * The steps after the upload.
     *
     * @param  Submission  $submission  with a remote id
     * @param  list<Signer>  $missing  the signers that the document does not have
     * @param  array<mixed>  $repeated  the email and key of the lines to remove first
     *
     * @phpstan-param list<array{string, string}>  $repeated
     */
    public function complete(
        Submission $submission,
        SignatureRequest $request,
        #[SensitiveParameter]
        array $missing,
        #[SensitiveParameter]
        array $repeated = [],
    ): Submission {
        $id = (string) $submission->remoteId;
        $address = $this->settings->webhookAddress();
        $send = new SendToSigners($id, (new PayloadBuilder)->send($request, $this->settings->timezone()));
        $options = $request->options instanceof D4SignOptions ? $request->options : new D4SignOptions;

        // Before the invitation, so that no event is lost.
        if ($address !== null) {
            $submission = $this->step($submission, 'webhook', fn () => $this->client->confirm(new RegisterWebhook($id, $address)));
        }

        $submission = $this->step($submission, 'signers', function () use ($id, $missing, $repeated, $options): void {
            $this->remove($id, $repeated);
            $this->add($id, $missing, $options->foreign);
        });

        return $this->step($submission, 'send', fn () => $this->client->send($send));
    }

    /**
     * Ends a document that was already sent: nothing is added or sent.
     *
     * @param  Submission  $submission  with a remote id
     * @param  array<mixed>  $repeated  the email and key of the lines to remove
     *
     * @phpstan-param list<array{string, string}>  $repeated
     */
    public function conclude(Submission $submission, #[SensitiveParameter] array $repeated): Submission
    {
        $this->guard($submission, fn () => $this->remove((string) $submission->remoteId, $repeated));
        $completed = $this->advance($submission, 'send');

        if (! $submission->completed) {
            Event::dispatch(new SubmissionStepCompleted($completed));
        }

        return $completed;
    }

    private function uploadOf(SignatureRequest $request, #[SensitiveParameter] string $contents): UploadDocument
    {
        $options = $request->options instanceof D4SignOptions ? $request->options : new D4SignOptions;

        return new UploadDocument(
            $options->safe ?? $this->settings->safe(),
            $contents,
            (new PayloadBuilder)->fileName($request->title),
            $options->folder ?? $this->settings->folder(),
        );
    }

    /**
     * @return string the id of the new document
     */
    private function create(#[SensitiveParameter] UploadDocument $upload, Submission $submission): string
    {
        try {
            return $this->client->upload($upload);
        } catch (PlanOrPermission|ProviderRejected|RateLimited $exception) {
            Event::dispatch(new SubmissionRejected($submission));

            throw $exception;
        } catch (ProviderUnavailable) {
            throw new UnknownOutcome(
                'D4Sign did not confirm the upload: the document may exist. Do not submit it again.',
                $submission,
            );
        }
    }

    /**
     * @param  Closure(): void  $call
     */
    private function step(
        Submission $submission,
        string $step,
        #[SensitiveParameter]
        Closure $call,
    ): Submission {
        $this->guard($submission, $call);
        $done = $this->advance($submission, $step);

        // Outside the guard: what a listener throws is not a failure of the provider.
        Event::dispatch(new SubmissionStepCompleted($done));

        return $done;
    }

    /**
     * @param  Closure(): void  $call
     */
    private function guard(Submission $submission, #[SensitiveParameter] Closure $call): void
    {
        try {
            $call();
        } catch (ESignatureException $exception) {
            throw $this->errors->partial($exception, $submission);
        }
    }

    /**
     * @param  array<mixed>  $lines
     *
     * @phpstan-param list<array{string, string}>  $lines
     */
    private function remove(string $id, #[SensitiveParameter] array $lines): void
    {
        foreach ($lines as [$email, $key]) {
            $this->client->confirm(new RemoveSigner($id, $email, $key));
        }
    }

    /**
     * @param  list<Signer>  $signers
     */
    private function add(string $id, #[SensitiveParameter] array $signers, bool $foreign): void
    {
        if ($signers === []) {
            return;
        }

        $rows = (new PayloadBuilder)->signers($signers, $foreign);

        $this->client->addSigners(new AddSigners($id, $rows), array_column($rows, 'email'));
    }

    private function advance(Submission $submission, string $step): Submission
    {
        return new Submission(
            $submission->id,
            $submission->connection,
            $submission->title,
            $submission->documentHashes,
            $submission->startedAt,
            $submission->remoteId,
            $step,
            $step === 'send',
        );
    }
}
