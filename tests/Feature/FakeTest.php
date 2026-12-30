<?php

declare(strict_types=1);

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\ESignatureManager;
use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Testing\ESignatureFake;
use ElePHPant\ESignature\Testing\FakeDriver;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    // A connection without settings, which the fake accepts.
    config()->set('esignature.default', 'testing');
});

function contract(string $title = 'Contract', string $contents = '%PDF-1.7 contract'): SignatureRequest
{
    return SignatureRequest::make($title)
        ->document(Document::fromContents($contents, 'contract.pdf'))
        ->signer(new Signer(name: 'Ann Doe', email: 'Ann@example.com'))
        ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link));
}

/**
 * @param  class-string<Throwable>  $class
 */
function caught(string $class, Closure $call): Throwable
{
    try {
        $call();
    } catch (Throwable $exception) {
        expect($exception)->toBeInstanceOf($class);

        return $exception;
    }

    throw new RuntimeException("No {$class} was thrown.");
}

function unknownOutcome(Closure $call): UnknownOutcome
{
    $exception = caught(UnknownOutcome::class, $call);
    assert($exception instanceof UnknownOutcome);

    return $exception;
}

/** @return ArrayObject<int, object> */
function submissionEvents(): ArrayObject
{
    /** @var ArrayObject<int, object> $events */
    $events = new ArrayObject;

    foreach ([SubmissionStarted::class, SubmissionStepCompleted::class, SubmissionRejected::class] as $class) {
        Event::listen($class, static function (object $event) use ($events): void {
            $events->append($event);
        });
    }

    return $events;
}

/**
 * @param  ArrayObject<int, object>  $events
 * @return list<string>
 */
function eventNames(ArrayObject $events): array
{
    return array_map(static fn (object $event): string => class_basename($event), array_values($events->getArrayCopy()));
}

/** A driver of the application, whose validation the fake has to use. */
function registerStrictDriver(): void
{
    config()->set('esignature.connections.strict', ['driver' => 'strict', 'strict' => true]);
    ESignature::extend('strict', static function (Application $app, array $config, string $name): Driver {
        /** @var array<string, mixed> $config */
        return new FixtureDriver($name, $config);
    });
}

test('fake() replaces the manager in the facade and in the container', function (): void {
    $real = app(ESignatureManager::class);
    $fake = ESignature::fake();

    expect($fake)->toBeInstanceOf(ESignatureFake::class)
        ->and($fake === $real)->toBeFalse()
        ->and(ESignature::getFacadeRoot())->toBe($fake)
        ->and(app(ESignatureManager::class))->toBe($fake);
});

test('every connection becomes a fake driver, the built ones included', function (): void {
    ESignature::fake();

    foreach ([ESignature::connection(), ESignature::connection('autentique'), ESignature::connection('nowhere')] as $driver) {
        expect($driver)->toBeInstanceOf(FakeDriver::class);
    }

    registerStrictDriver();
    $built = ESignature::build(['driver' => 'strict'], 'tenant');

    expect($built)->toBeInstanceOf(FakeDriver::class)
        ->and($built->connection())->toBe('tenant')
        ->and(ESignature::connection()->connection())->toBe('testing')
        ->and(ESignature::connection('testing'))->toBe(ESignature::connection());
});

test('build() of the fake refuses the name of a configured connection', function (string $name): void {
    config()->set('esignature.connections.on-demand', ['driver' => 'autentique']);
    ESignature::fake();

    $error = caught(InvalidConfiguration::class, fn () => ESignature::build(['driver' => 'autentique'], $name));

    expect($error->getMessage())->toBe("The name \"{$name}\" belongs to a configured connection.");
})->with(['autentique', 'on-demand']);

test('build() of the fake refuses what the manager refuses', function (): void {
    ESignature::fake();

    caught(InvalidConfiguration::class, fn () => ESignature::build(['driver' => 'unregistered'], 'tenant'));
    caught(InvalidConfiguration::class, fn () => ESignature::build(['token' => 'x'], 'tenant'));
});

test('validate is the one of the configured driver', function (): void {
    registerStrictDriver();
    $fake = ESignature::fake();
    $empty = SignatureRequest::make('Contract');

    ESignature::validate($empty);
    caught(InvalidRequest::class, fn () => ESignature::connection('strict')->validate($empty));
    caught(InvalidRequest::class, fn () => ESignature::connection('strict')->submit($empty));
    caught(InvalidRequest::class, fn () => ESignature::build(['driver' => 'strict', 'strict' => true], 'tenant')->submit($empty));

    $fake->assertNothingSubmitted();
});

test('a driver registered after fake() is used too', function (): void {
    ESignature::fake();
    registerStrictDriver();

    caught(InvalidRequest::class, fn () => ESignature::connection('strict')->validate(SignatureRequest::make('Contract')));
});

test('a configured connection whose driver is not registered is refused, as without the fake', function (): void {
    config()->set('esignature.connections.broken', ['driver' => 'acme']);
    ESignature::fake();

    caught(InvalidConfiguration::class, fn () => ESignature::connection('broken')->submit(contract()));
});

test('a second fake() starts clean and keeps the drivers', function (): void {
    registerStrictDriver();
    ESignature::fake()->submit(contract());
    $second = ESignature::fake();

    $second->assertNothingSubmitted();
    caught(InvalidRequest::class, fn () => $second->connection('strict')->validate(SignatureRequest::make('Contract')));
});

test('submit returns a completed submission and dispatches the two events', function (): void {
    $events = submissionEvents();
    ESignature::fake();

    $submission = ESignature::submit(contract());

    expect($submission->completed)->toBeTrue()
        ->and($submission->connection)->toBe('testing')
        ->and($submission->title)->toBe('Contract')
        ->and($submission->lastStep)->toBe('create')
        ->and($submission->remoteId)->not->toBeNull()
        ->and($submission->documentHashes)->toBe([hash('sha256', '%PDF-1.7 contract')])
        ->and($submission->remote?->status)->toBe(Status::Pending)
        ->and(eventNames($events))->toBe(['SubmissionStarted', 'SubmissionStepCompleted']);
});

test('nothing is sent when a listener of SubmissionStarted fails', function (): void {
    $fake = ESignature::fake();
    $fake->throwOnNextSubmit(new ProviderRejected('Refused.'));
    /** @var ArrayObject<int, true> $failures */
    $failures = new ArrayObject([true]);
    Event::listen(SubmissionStarted::class, static function () use ($failures): void {
        if ($failures->count() > 0) {
            throw new LogicException('The submission could not be saved.');
        }
    });

    caught(LogicException::class, fn () => $fake->submit(contract()));
    $fake->assertNothingSubmitted();

    // The outcome waits for a request that is really sent.
    $failures->exchangeArray([]);
    caught(ProviderRejected::class, fn () => $fake->submit(contract()));
});

test('find returns a pending request with one state per signer', function (): void {
    ESignature::fake();
    $submission = ESignature::submit(contract()->expiresAt(new DateTimeImmutable('2030-03-31')));

    $remote = ESignature::find(reference($submission));

    expect($remote->status)->toBe(Status::Pending)
        ->and($remote->title)->toBe('Contract')
        ->and([$remote->signerCount, $remote->signedCount, $remote->declinedCount])->toBe([2, 0, 0])
        ->and($remote->expiresAt?->format('Y-m-d'))->toBe('2030-03-31')
        ->and($remote->signers[0]->name)->toBe('Ann Doe')
        ->and($remote->signers[0]->status)->toBe(SignerStatus::Pending)
        ->and($remote->signers[0]->signingUrl)->toBeNull()
        ->and($remote->signers[1]->signingUrl)->toStartWith('https://example.test/')
        ->and($remote->signers[0]->id)->not->toBe($remote->signers[1]->id);
});

function reference(Submission $submission): RequestReference
{
    return $submission->reference() ?? throw new RuntimeException('The submission has no remote id.');
}

test('a signer with only a name and no channel gets a link', function (): void {
    ESignature::fake();
    $submission = ESignature::submit(contract()->signer(new Signer(name: 'Carol Poe')));

    expect(ESignature::find(reference($submission))->signers[2]->signingUrl)->toStartWith('https://example.test/');
});

test('markSigned signs one signer, then everyone', function (): void {
    $fake = ESignature::fake();
    $reference = reference($fake->submit(contract()));
    $first = $fake->find($reference)->signers[0]->id;

    $fake->markSigned($reference, $first);
    $partial = $fake->find($reference);

    expect($partial->status)->toBe(Status::Pending)
        ->and($partial->signedCount)->toBe(1)
        ->and($partial->signers[0]->status)->toBe(SignerStatus::Signed)
        ->and($partial->signers[0]->signedAt)->not->toBeNull()
        ->and($partial->signers[1]->status)->toBe(SignerStatus::Pending);

    $fake->markSigned($reference);
    $complete = $fake->find($reference);

    expect($complete->status)->toBe(Status::Completed)
        ->and($complete->signedCount)->toBe(2);
});

test('markDeclined declines the request and keeps the reason', function (): void {
    $fake = ESignature::fake();
    $reference = reference($fake->submit(contract()));
    [$ann, $bob] = $fake->find($reference)->signers;

    $fake->markDeclined($reference, $ann->id, 'Wrong amount.');
    $remote = $fake->find($reference);

    expect($remote->status)->toBe(Status::Declined)
        ->and($remote->declinedCount)->toBe(1)
        ->and($remote->signers[0]->status)->toBe(SignerStatus::Declined)
        ->and($remote->signers[0]->declineReason)->toBe('Wrong amount.')
        ->and($remote->signers[0]->declinedAt)->not->toBeNull();

    // Everyone who has not answered yet: an answer is never replaced.
    $fake->markSigned($reference);

    expect($fake->find($reference)->signers[0]->status)->toBe(SignerStatus::Declined)
        ->and($fake->find($reference)->signers[1]->status)->toBe(SignerStatus::Signed)
        ->and($fake->find($reference)->status)->toBe(Status::Declined);

    caught(InvalidArgumentException::class, fn () => $fake->markSigned($reference, $ann->id));
    caught(InvalidArgumentException::class, fn () => $fake->markDeclined($reference, $bob->id));
});

test('marking what does not exist fails', function (): void {
    $fake = ESignature::fake();
    $reference = reference($fake->submit(contract()));

    caught(InvalidArgumentException::class, fn () => $fake->markSigned($reference, 'nobody'));
    caught(InvalidArgumentException::class, fn () => $fake->markDeclined($reference, 'nobody'));
    caught(RequestNotFound::class, fn () => $fake->markSigned(new RequestReference('testing', 'nothing')));
    caught(RequestNotFound::class, fn () => $fake->markDeclined(new RequestReference('testing', 'nothing'), 'signer-1'));
});

test('the original that comes back is a PDF other than the one sent', function (string $contents): void {
    ESignature::fake();
    $reference = reference(ESignature::submit(contract(contents: $contents)));

    $original = ESignature::download($reference, Artifact::Original);

    expect($original)->toStartWith('%PDF-')
        ->and($original === $contents)->toBeFalse()
        ->and(hash('sha256', $original) === hash('sha256', $contents))->toBeFalse();
})->with(['%PDF-1.7 contract', '%PDF-', 'not a PDF']);

test('the signed file is not available until someone signs', function (): void {
    $fake = ESignature::fake();
    $reference = reference($fake->submit(contract()));

    $error = caught(ArtifactNotAvailable::class, fn () => $fake->download($reference, Artifact::Signed));
    assert($error instanceof ArtifactNotAvailable);

    expect($error->artifact)->toBe(Artifact::Signed)->and($error->connection)->toBe('testing');

    $fake->markSigned($reference, $fake->find($reference)->signers[0]->id);

    $signed = $fake->download($reference, Artifact::Signed);

    expect($signed)->toStartWith('%PDF-')
        ->and($signed === $fake->download($reference, Artifact::Original))->toBeFalse();
});

test('an unknown id, or one of another connection, is not found', function (): void {
    $fake = ESignature::fake();
    $submitted = reference($fake->submit(contract()));
    $unknown = new RequestReference('testing', 'nothing');

    foreach ([
        fn () => $fake->find($unknown),
        fn () => $fake->download($unknown, Artifact::Original),
        fn () => $fake->find(new RequestReference('other', $submitted->id)),
    ] as $call) {
        caught(RequestNotFound::class, $call);
    }
});

test('unknownOutcomeOnNextSubmit with a created document gives it as a candidate of resume', function (): void {
    $events = submissionEvents();
    $fake = ESignature::fake();
    $fake->unknownOutcomeOnNextSubmit();

    $outcome = unknownOutcome(fn () => $fake->submit(contract()));

    expect($outcome->candidates)->toBe([])
        ->and($outcome->submission->remoteId)->toBeNull()
        ->and($outcome->submission->completed)->toBeFalse()
        ->and($outcome->connection)->toBe('testing')
        ->and(eventNames($events))->toBe(['SubmissionStarted']);

    $first = unknownOutcome(fn () => $fake->resume($outcome->submission, contract()));
    $second = unknownOutcome(fn () => $fake->resume($outcome->submission, contract()));

    expect($first->candidates)->toHaveCount(1)
        ->and($second->candidates)->toEqual($first->candidates);

    $resumed = $fake->resume($outcome->submission->withRemoteId($first->candidates[0]->id), contract());

    expect($resumed->completed)->toBeTrue()
        ->and($resumed->lastStep)->toBe('create')
        ->and($resumed->remoteId)->toBe($first->candidates[0]->id)
        ->and($resumed->remote?->status)->toBe(Status::Pending)
        ->and(eventNames($events))->toBe(['SubmissionStarted', 'SubmissionStepCompleted']);

    // Already complete: nothing to announce again.
    $fake->resume($resumed, contract());

    expect($events)->toHaveCount(2);
    $fake->assertSubmittedCount(1);
});

test('unknownOutcomeOnNextSubmit without a document leaves resume with no candidate', function (): void {
    $fake = ESignature::fake();
    $fake->unknownOutcomeOnNextSubmit(created: false);

    $outcome = unknownOutcome(fn () => $fake->submit(contract()));
    $resume = unknownOutcome(fn () => $fake->resume($outcome->submission, contract()));

    expect($resume->candidates)->toBe([])->and($resume->submission)->toBe($outcome->submission);
    $fake->assertSubmittedCount(1);

    // Only the next one.
    expect($fake->submit(contract())->completed)->toBeTrue();
});

test('the candidates of resume follow the title, the signers and the time of the submission', function (): void {
    $fake = ESignature::fake();

    Date::setTestNow(new DateTimeImmutable('2030-01-01 10:00:00'));
    $fake->submit(contract());

    Date::setTestNow(new DateTimeImmutable('2030-01-01 12:00:00'));
    $fake->submit(contract('Contract 2'));
    $fake->submit(contract()->signer(new Signer(email: 'carol@example.com')));
    $fake->submit(SignatureRequest::make('Contract')
        ->signer(new Signer(email: 'ann@example.com'))
        ->signer(new Signer(name: 'Dee Poe', channel: DeliveryChannel::Link)));
    $fake->connection('other')->submit(contract());
    $same = $fake->submit(contract());

    $fake->unknownOutcomeOnNextSubmit(created: false);
    $outcome = unknownOutcome(fn () => $fake->submit(contract()));

    expect(unknownOutcome(fn () => $fake->resume($outcome->submission, contract()))->candidates)
        ->toEqual([reference($same)]);
});

test('resume refuses another title, other contents or an id of another request', function (): void {
    $fake = ESignature::fake();
    $submission = $fake->submit(contract());
    $other = $fake->submit(contract('Another'));

    caught(InvalidRequest::class, fn () => $fake->resume($submission, contract('Contract (changed)')));
    caught(InvalidRequest::class, fn () => $fake->resume($submission, contract(contents: '%PDF-1.7 changed')));
    caught(InvalidRequest::class, fn () => $fake->resume($submission->withRemoteId(reference($other)->id), contract()));
    caught(RequestNotFound::class, fn () => $fake->resume($submission->withRemoteId('nothing'), contract()));
});

test('a refusal of the provider is dispatched as rejected, once', function (ESignatureException $exception): void {
    $events = submissionEvents();
    $fake = ESignature::fake();
    $fake->throwOnNextSubmit($exception);

    expect(caught($exception::class, fn () => $fake->submit(contract())))->toBe($exception)
        ->and(eventNames($events))->toBe(['SubmissionStarted', 'SubmissionRejected']);

    $fake->assertSubmittedCount(1);
    expect($fake->submit(contract())->completed)->toBeTrue();
})->with([
    fn () => new ProviderRejected('Refused.'),
    fn () => new InvalidRequest('Invalid.'),
    fn () => new PlanOrPermission('No credits.'),
    fn () => new RateLimited('Slow down.', 30),
]);

test('what a driver raises before sending is raised before any event', function (ESignatureException $exception): void {
    $events = submissionEvents();
    $fake = ESignature::fake();
    $fake->throwOnNextSubmit($exception);

    expect(caught($exception::class, fn () => $fake->submit(contract())))->toBe($exception)
        ->and($events)->toHaveCount(0);

    $fake->assertNothingSubmitted();
    expect($fake->submit(contract())->completed)->toBeTrue();
})->with([
    fn () => new InvalidConfiguration('No token.'),
    fn () => new UnsupportedFeature('No WhatsApp.', 'whatsapp'),
]);

test('an exception that is not an answer to a submission is thrown after the start', function (): void {
    $events = submissionEvents();
    $fake = ESignature::fake();
    $fake->throwOnNextSubmit(new InvalidWebhook('Odd.'));

    caught(InvalidWebhook::class, fn () => $fake->submit(contract()));

    expect(eventNames($events))->toBe(['SubmissionStarted']);
});

test('an UnknownOutcome given to the fake carries the submission that was sent', function (): void {
    $fake = ESignature::fake();
    $candidates = [new RequestReference('testing', 'remote-1')];
    $fake->throwOnNextSubmit(new UnknownOutcome('Lost.', submission(), $candidates));

    $outcome = unknownOutcome(fn () => $fake->submit(contract()));

    expect($outcome->getMessage())->toBe('Lost.')
        ->and($outcome->candidates)->toBe($candidates)
        ->and($outcome->submission->title)->toBe('Contract')
        ->and($outcome->connection)->toBe('testing')
        ->and(unknownOutcome(fn () => $fake->resume($outcome->submission, contract()))->candidates)->toBe([]);
});

test('the last outcome set for the next submit wins', function (): void {
    $fake = ESignature::fake();

    $fake->throwOnNextSubmit(new ProviderRejected('Refused.'));
    $fake->unknownOutcomeOnNextSubmit();
    caught(UnknownOutcome::class, fn () => $fake->submit(contract()));

    $fake->unknownOutcomeOnNextSubmit();
    $fake->throwOnNextSubmit(new ProviderRejected('Refused.'));
    caught(ProviderRejected::class, fn () => $fake->submit(contract()));
});

test('assertSubmitted passes with a request that the callback accepts', function (): void {
    $fake = ESignature::fake();
    $fake->connection('other')->submit(contract('First'));

    $fake->assertSubmitted();
    ESignature::assertSubmitted(
        fn (SignatureRequest $request, string $connection): bool => $request->title === 'First' && $connection === 'other',
    );
});

test('assertSubmitted fails with no request, or none that the callback accepts', function (): void {
    $fake = ESignature::fake();

    expect(fn () => $fake->assertSubmitted())->toThrow(AssertionFailedError::class, 'No request was submitted.');

    $fake->submit(contract());

    expect(fn () => $fake->assertSubmitted(fn (): bool => false))
        ->toThrow(AssertionFailedError::class, 'No submitted request matches.');
});

test('assertNothingSubmitted passes with nothing and fails after a submit', function (): void {
    $fake = ESignature::fake();

    $fake->assertNothingSubmitted();
    $fake->submit(contract());

    expect(fn () => $fake->assertNothingSubmitted())->toThrow(AssertionFailedError::class, '1 request');
});

test('assertSubmittedCount passes with the number of submits and fails with another', function (): void {
    $fake = ESignature::fake();
    $fake->assertSubmittedCount(0);
    $fake->submit(contract());
    $fake->connection('other')->submit(contract());

    $fake->assertSubmittedCount(2);

    expect(fn () => $fake->assertSubmittedCount(1))->toThrow(AssertionFailedError::class);
});

function phoneContract(DeliveryChannel $channel, ?string $name = 'Ann Doe'): SignatureRequest
{
    return SignatureRequest::make('Contract')
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(name: $name, phone: '+5511900000000', channel: $channel))
        ->signer(new Signer(email: 'bob@example.com'))
        ->signer(new Signer(name: 'Carol Poe', channel: DeliveryChannel::Link));
}

test('a signer by phone comes without email and signing link, on any connection', function (DeliveryChannel $channel, string $connection): void {
    $driver = ESignature::fake()->connection($connection);

    $remote = $driver->submit(phoneContract($channel))->remote;
    assert($remote !== null);
    [$ann, $bob, $carol] = $remote->signers;

    expect([$ann->name, $ann->email, $ann->signingUrl])->toBe(['Ann Doe', null, null])
        ->and($bob->email)->toBe('bob@example.com')
        ->and($carol->signingUrl)->not->toBeNull();
})->with([DeliveryChannel::WhatsApp, DeliveryChannel::Sms])->with(['testing', 'autentique']);

test('the fake refuses a signer by phone as the driver does', function (): void {
    $fake = ESignature::fake();
    $request = SignatureRequest::make('Contract')
        ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
        ->signer(new Signer(email: 'ann@example.com', phone: '11900000000', channel: DeliveryChannel::Sms));

    $exception = caught(InvalidRequest::class, fn () => $fake->connection('autentique')->submit($request));

    assert($exception instanceof InvalidRequest);
    expect(array_keys($exception->errors))->toBe(['signers.0.phone', 'signers.0.channel']);
    $fake->assertNothingSubmitted();
});

test('the candidates of resume tell channels and names of signers by phone apart', function (SignatureRequest $other, bool $same): void {
    $fake = ESignature::fake();
    $sent = phoneContract(DeliveryChannel::WhatsApp);
    $fake->submit($other);

    $fake->unknownOutcomeOnNextSubmit(created: false);
    $outcome = unknownOutcome(fn () => $fake->submit($sent));

    expect(unknownOutcome(fn () => $fake->resume($outcome->submission, $sent))->candidates)->toHaveCount($same ? 1 : 0);
})->with([
    'the same' => [fn () => phoneContract(DeliveryChannel::WhatsApp), true],
    'spaces around the name' => [fn () => phoneContract(DeliveryChannel::WhatsApp, ' Ann Doe '), true],
    'SMS' => [fn () => phoneContract(DeliveryChannel::Sms), false],
    'another name' => [fn () => phoneContract(DeliveryChannel::WhatsApp, 'Ann Roe'), false],
    'no name' => [fn () => phoneContract(DeliveryChannel::WhatsApp, null), false],
]);

test('an email given with a phone channel is not kept or compared, on a connection without rules', function (): void {
    $fake = ESignature::fake();
    $request = contract()->signer(new Signer(email: 'carol@example.com', phone: '+5511900000000', channel: DeliveryChannel::Sms));
    $fake->unknownOutcomeOnNextSubmit();

    $outcome = unknownOutcome(fn () => $fake->submit($request));
    $candidates = unknownOutcome(fn () => $fake->resume($outcome->submission, $request))->candidates;

    expect($candidates)->toHaveCount(1)
        ->and($fake->find($candidates[0])->signers[2]->email)->toBeNull();
});

test('a blank email or phone does not stop a signer from being one by link, as in the driver', function (?string $email, ?string $phone): void {
    $fake = ESignature::fake();
    $sent = SignatureRequest::make('Contract')->signer(new Signer(name: 'Ann', email: $email, phone: $phone));
    $fake->unknownOutcomeOnNextSubmit();
    $outcome = unknownOutcome(fn () => $fake->submit($sent));

    $candidates = unknownOutcome(fn () => $fake->resume($outcome->submission, $sent))->candidates;
    $another = SignatureRequest::make('Contract')->signer(new Signer(name: 'Bob', email: $email, phone: $phone));

    expect($candidates)->toHaveCount(1)
        ->and($fake->find($candidates[0])->signers[0]->signingUrl)->not->toBeNull()
        ->and(unknownOutcome(fn () => $fake->resume($outcome->submission, $another))->candidates)->toBe([]);
})->with([
    'empty email' => ['', null],
    'blank phone' => [null, '  '],
]);
