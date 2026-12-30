<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use Closure;
use DateTimeImmutable;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\ESignatureServiceProvider;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Orchestra\Testbench\TestCase;
use RuntimeException;
use Saloon\Config;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Throwable;

/**
 * The contract of a driver as a test suite. Extend it, give the three abstract methods and run it with PHPUnit or
 * Pest. It needs orchestra/testbench.
 *
 * It counts the requests made with Saloon, which the package uses, and refuses the ones without a mock for the rest
 * of the process. It does not see any other HTTP client, the one of Laravel included: with such a driver, override
 * providerCalls(), or the tests about calls to the provider prove nothing.
 */
abstract class DriverContractTestCase extends TestCase
{
    private static bool $saloonWatched = false;

    private static int $saloonRequests = 0;

    /** @var list<SubmissionStarted|SubmissionStepCompleted|SubmissionRejected> */
    private array $events = [];

    /** The driver under test. A test with a scenario calls arrange() before it. */
    abstract protected function driver(): Driver;

    /**
     * A request that the driver accepts, with at least one document and one signer. Keep the data of the signers out of
     * the title, and long enough not to match by chance: the suite looks for it in what a submission stores.
     */
    abstract protected function request(): SignatureRequest;

    /** Fakes the provider so that it behaves as the scenario says. */
    abstract protected function arrange(Scenario $scenario): void;

    /** A secret that no exception may show. Override it when the driver does not take it from the configuration. */
    protected function token(): ?string
    {
        // Read by key: a dot in the name would reach inside a connection.
        $connections = config('esignature.connections');
        $connection = is_array($connections) ? $connections[$this->driver()->connection()] ?? null : null;
        $token = is_array($connection) ? $connection['token'] ?? null : null;

        return is_string($token) ? $token : null;
    }

    /**
     * How many calls have reached the provider so far. Only the difference between two readings is used. The default
     * counts the requests of Saloon: override it when the driver uses another client.
     */
    protected function providerCalls(): int
    {
        return self::$saloonRequests;
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [ESignatureServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Each call adds a global middleware to Saloon, so only once.
        if (! self::$saloonWatched) {
            Config::preventStrayRequests();
            Config::globalMiddleware()->onRequest(static function (): void {
                self::$saloonRequests++;
            });
            self::$saloonWatched = true;
        }

        MockClient::destroyGlobal();
        $this->events = [];

        foreach ([SubmissionStarted::class, SubmissionStepCompleted::class, SubmissionRejected::class] as $class) {
            Event::listen($class, function (SubmissionStarted|SubmissionStepCompleted|SubmissionRejected $event): void {
                $this->events[] = $event;
            });
        }
    }

    protected function tearDown(): void
    {
        MockClient::destroyGlobal();

        parent::tearDown();
    }

    public function test_validate_accepts_the_request_without_any_http_call(): void
    {
        $this->assertNoHttpCall(fn () => $this->driver()->validate($this->request()));

        $this->assertSame([], $this->events);
    }

    public function test_an_invalid_request_is_refused_before_any_http_call_and_without_events(): void
    {
        // No title, document or signer: no provider can take it.
        $invalid = new SignatureRequest('');

        $this->assertNoHttpCall(function () use ($invalid): void {
            foreach ([
                'validate' => fn () => $this->driver()->validate($invalid),
                'submit' => fn () => $this->driver()->submit($invalid),
            ] as $method => $call) {
                try {
                    $call();
                    $this->fail("{$method}() accepted a request without a title, a document or a signer.");
                } catch (InvalidRequest|UnsupportedFeature) {
                    $this->addToAssertionCount(1);
                }
            }
        });

        $this->assertSame([], $this->events);
    }

    public function test_a_successful_submission_dispatches_started_and_then_its_steps(): void
    {
        $this->arrange(Scenario::SubmitSucceeds);
        $driver = $this->driver();
        $request = $this->request();

        $submission = $driver->submit($request);

        $this->assertTrue($submission->completed);
        $this->assertNotNull($submission->remoteId);
        $this->assertSame($driver->connection(), $submission->connection);
        $this->assertSame($request->title, $submission->title);
        $this->assertSame(
            array_map(static fn ($document): string => hash('sha256', $document->contents()), $request->documents),
            $submission->documentHashes,
        );

        $names = $this->eventNames();
        $this->assertSame(SubmissionStarted::class, $names[0] ?? null);
        $this->assertNotSame([], array_slice($names, 1), 'No step was announced.');
        $this->assertSame([SubmissionStepCompleted::class], array_values(array_unique(array_slice($names, 1))));
        $this->assertSame($submission->id, $this->events[0]->submission->id);
        $this->assertNull($this->events[0]->submission->remoteId, 'SubmissionStarted comes before the provider answers.');
        $last = end($this->events);
        $this->assertSame($submission->remoteId, $last === false ? null : $last->submission->remoteId);
    }

    public function test_nothing_is_sent_when_a_listener_of_submission_started_fails(): void
    {
        $this->arrange(Scenario::SubmitSucceeds);
        $failure = new RuntimeException('The submission could not be stored.');
        Event::listen(SubmissionStarted::class, static fn () => throw $failure);
        $calls = $this->providerCalls();

        try {
            $this->driver()->submit($this->request());
            $this->fail('submit() went on after a listener of SubmissionStarted failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame($calls, $this->providerCalls(), 'The provider was called before SubmissionStarted.');
    }

    public function test_a_refused_submission_dispatches_started_and_then_rejected(): void
    {
        $this->arrange(Scenario::SubmitRejected);

        $this->assertContractException(ProviderRejected::class, fn () => $this->driver()->submit($this->request()));
        $this->assertSame([SubmissionStarted::class, SubmissionRejected::class], $this->eventNames());
    }

    public function test_a_rate_limited_submission_is_a_refusal(): void
    {
        $this->arrange(Scenario::SubmitRateLimited);

        $this->assertContractException(RateLimited::class, fn () => $this->driver()->submit($this->request()));
        $this->assertSame([SubmissionStarted::class, SubmissionRejected::class], $this->eventNames());
    }

    public function test_a_submission_without_answer_has_an_unknown_outcome(): void
    {
        $this->arrange(Scenario::SubmitOutcomeUnknown);

        $unknown = $this->submitWithUnknownOutcome();

        $this->assertFalse($unknown->submission->completed);
        $this->assertSame(SubmissionStarted::class, $this->eventNames()[0] ?? null);
        $this->assertNotContains(SubmissionRejected::class, $this->eventNames());
        $this->assertSame($unknown->submission->id, $this->events[0]->submission->id);

        foreach ($this->events as $event) {
            $this->assertFalse($event->submission->completed, 'A submission with an unknown outcome was announced as completed.');
        }
    }

    public function test_a_submission_survives_storage_and_carries_no_signer(): void
    {
        $this->arrange(Scenario::SubmitSucceeds);
        // One request for both: request() may make other data each time.
        $request = $this->request();

        $this->assertStorable($this->driver()->submit($request), $request);
    }

    public function test_the_submission_of_an_unknown_outcome_can_be_stored_too(): void
    {
        $this->arrange(Scenario::SubmitOutcomeUnknown);
        $request = $this->request();

        $this->assertStorable($this->submitWithUnknownOutcome($request)->submission, $request);
    }

    public function test_resume_of_a_submission_without_answer_adopts_and_creates_nothing(): void
    {
        $this->arrange(Scenario::SubmitOutcomeUnknown);
        $submission = $this->submitWithUnknownOutcome()->submission;
        $this->events = [];
        $candidates = [];

        // Twice: a driver that created a document in the first call would offer one more candidate in the second.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $this->driver()->resume($submission, $this->request());
                $this->fail('resume() of a submission without a remote id must raise UnknownOutcome.');
            } catch (UnknownOutcome $exception) {
                $this->assertNull($exception->submission->remoteId, 'resume() adopted a document by guess.');
                $this->assertFalse($exception->submission->completed);
                $candidates[] = count($exception->candidates);
            }
        }

        $this->assertCount(1, array_unique($candidates), 'resume() created a document.');
        $this->assertSame([], $this->events, 'resume() announced a submission.');
    }

    public function test_resume_of_a_refused_submission_creates_nothing(): void
    {
        $this->arrange(Scenario::SubmitRejected);
        $this->assertContractException(ProviderRejected::class, fn () => $this->driver()->submit($this->request()));
        $rejected = end($this->events);
        $this->assertInstanceOf(SubmissionRejected::class, $rejected);
        $this->events = [];

        // Twice: a driver that created a document in the first call would find it in the second.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $this->driver()->resume($rejected->submission, $this->request());
                $this->fail('resume() of a submission without a remote id must raise UnknownOutcome.');
            } catch (UnknownOutcome $exception) {
                $this->assertSame([], $exception->candidates, 'The provider refused: there is no document to find.');
            }
        }

        $this->assertSame([], $this->events, 'resume() announced a submission.');
    }

    public function test_resume_refuses_a_request_that_is_not_the_one_submitted(): void
    {
        $this->arrange(Scenario::RequestPending);
        $request = $this->request();
        $submitted = $this->driver()->submit($request);
        $document = $request->documents[0];

        $others = [
            'another title' => new SignatureRequest($request->title.' (changed)', $request->documents, $request->signers, $request->message, $request->expiresAt, $request->options),
            'other contents' => new SignatureRequest($request->title, [
                Document::fromContents($document->contents()."\n% changed", $document->name()),
                ...array_slice($request->documents, 1),
            ], $request->signers, $request->message, $request->expiresAt, $request->options),
        ];
        $this->events = [];

        foreach ($others as $what => $other) {
            try {
                $this->driver()->resume($submitted, $other);
                $this->fail("resume() accepted a request with {$what}.");
            } catch (InvalidRequest) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame([], $this->events, 'resume() announced a submission.');
    }

    public function test_resume_confirms_a_known_remote_id_without_submitting_again(): void
    {
        $this->arrange(Scenario::RequestPending);
        $submitted = $this->driver()->submit($this->request());
        $incomplete = Submission::fromArray(['completed' => false, 'last_step' => null] + $submitted->toArray());
        $this->events = [];

        $resumed = $this->driver()->resume($incomplete, $this->request());

        $this->assertTrue($resumed->completed);
        $this->assertSame($submitted->id, $resumed->id);
        $this->assertSame($submitted->remoteId, $resumed->remoteId);
        $this->assertNotSame([], $this->events, 'The step that was confirmed was not announced.');
        $this->assertSame([SubmissionStepCompleted::class], array_values(array_unique($this->eventNames())));
    }

    public function test_a_missing_request_is_not_found(): void
    {
        $this->arrange(Scenario::RequestMissing);
        $reference = new RequestReference($this->driver()->connection(), 'missing-request');

        $exception = $this->assertContractException(RequestNotFound::class, fn () => $this->driver()->find($reference));

        $this->assertSame($reference->id, $exception->reference->id);
    }

    public function test_resume_of_a_missing_request_creates_nothing(): void
    {
        $this->arrange(Scenario::RequestMissing);
        $request = $this->request();
        $submission = new Submission(
            '01JG00000000000000000000AA',
            $this->driver()->connection(),
            $request->title,
            array_map(static fn ($document): string => hash('sha256', $document->contents()), $request->documents),
            new DateTimeImmutable,
            'missing-request',
        );

        $this->assertContractException(RequestNotFound::class, fn () => $this->driver()->resume($submission, $request));
        $this->assertSame([], $this->events);
    }

    public function test_a_signed_file_that_does_not_exist_yet_is_not_available(): void
    {
        $this->arrange(Scenario::SignedNotAvailable);
        $reference = $this->driver()->submit($this->request())->reference();
        $this->assertNotNull($reference);

        $exception = $this->assertContractException(
            ArtifactNotAvailable::class,
            fn () => $this->driver()->download($reference, Artifact::Signed),
        );

        $this->assertSame(Artifact::Signed, $exception->artifact);
    }

    /**
     * The exception of the package that the call raises, with no previous one and no secret in its message.
     *
     * @template T of ESignatureException
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function assertContractException(string $class, Closure $call): ESignatureException
    {
        try {
            $call();
        } catch (Throwable $exception) {
            $this->assertInstanceOf($class, $exception);
            $this->assertNull($exception->getPrevious(), 'A previous exception can carry the request, with its token.');

            $token = $this->token();

            if ($token !== null && $token !== '') {
                $this->assertStringNotContainsString($token, $exception->getMessage());
            }

            return $exception;
        }

        $this->fail("No {$class} was raised.");
    }

    private function submitWithUnknownOutcome(?SignatureRequest $request = null): UnknownOutcome
    {
        $request ??= $this->request();

        return $this->assertContractException(UnknownOutcome::class, fn () => $this->driver()->submit($request));
    }

    private function assertStorable(Submission $submission, SignatureRequest $request): void
    {
        $data = $submission->toArray();

        $this->assertSame($data, Submission::fromArray($data)->toArray());

        $stored = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).serialize($submission);
        $signers = $request->signers;
        $this->assertNotSame([], $signers, 'request() needs a signer.');

        foreach ($signers as $signer) {
            foreach ([$signer->name, $signer->email, $signer->phone, $signer->cpf] as $value) {
                if ($value !== null && $value !== '') {
                    $this->assertStringNotContainsString($value, $stored, 'A submission carries data of a signer.');
                }
            }
        }
    }

    private function assertNoHttpCall(Closure $call): void
    {
        // Every request is answered here and recorded, so it is seen even when the driver catches what follows.
        $saloon = MockClient::global(['*' => MockResponse::make()]);
        $calls = $this->providerCalls();

        $call();

        $saloon->assertNothingSent();
        $this->assertSame($calls, $this->providerCalls(), 'The provider was called.');
    }

    /**
     * @return list<class-string>
     */
    private function eventNames(): array
    {
        return array_map(static fn (object $event): string => $event::class, $this->events);
    }
}
