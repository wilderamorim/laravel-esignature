<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use Closure;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\ESignatureManager;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\RequestNotFound;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;
use SensitiveParameter;

/**
 * The manager that ESignature::fake() puts in the place of the real one. Every connection is a FakeDriver, no provider
 * is called and what is submitted stays in memory.
 *
 * It does not reproduce plan rules, limits, deadlines or webhooks, and it has no capabilities.
 */
final class ESignatureFake extends ESignatureManager
{
    private readonly ESignatureManager $manager;

    /** @var array<string, FakeDriver> */
    private array $drivers = [];

    /** @phpstan-var list<array{SignatureRequest, string}> each request that was sent, with its connection */
    private array $submitted = [];

    /** @var array<string, array<string, RemoteRequest>> the documents of the pretend provider, by connection and id */
    private array $documents = [];

    /** @var array<string, array<string, SignatureRequest>> what each document was made from, by connection and id */
    private array $requests = [];

    private ?ESignatureException $nextException = null;

    private ?bool $nextUnknownCreates = null;

    /**
     * @param  ESignatureManager  $manager  the one being replaced, which knows the drivers and their validation
     *
     * @internal use ESignature::fake()
     */
    public function __construct(Application $app, ESignatureManager $manager)
    {
        parent::__construct($app);

        // Fakes do not stack: a second one starts clean over the real manager.
        $this->manager = $manager instanceof self ? $manager->manager : $manager;
    }

    public function connection(?string $name = null): Driver
    {
        $name ??= $this->defaultConnection();

        return $this->drivers[$name] ??= new FakeDriver($this, $name, function (SignatureRequest $request) use ($name): void {
            // A connection that is not configured has no rules of its own: anything goes.
            if (array_key_exists($name, $this->configuredConnections())) {
                $this->manager->connection($name)->validate($request);
            }
        });
    }

    /**
     * Refuses what the real manager refuses, and validates as the driver of the given configuration does.
     *
     * @param  array<string, mixed>  $config
     */
    public function build(#[SensitiveParameter] array $config, string $name = 'on-demand'): Driver
    {
        return new FakeDriver($this, $name, $this->manager->build($config, $name)->validate(...));
    }

    public function extend(string $driver, Closure $factory): static
    {
        $this->manager->extend($driver, $factory);

        return $this;
    }

    /**
     * A request counts as submitted once it is sent, whatever the answer. One refused by the validation does not.
     *
     * The callback gets the request and the connection.
     *
     * @phpstan-param  ?Closure(SignatureRequest, string): bool  $callback
     */
    public function assertSubmitted(?Closure $callback = null): void
    {
        Assert::assertNotEmpty($this->submitted, 'No request was submitted.');

        if ($callback === null) {
            return;
        }

        $matching = array_filter($this->submitted, static fn (array $sent): bool => $callback(...$sent) === true);

        Assert::assertNotEmpty($matching, 'No submitted request matches.');
    }

    public function assertNothingSubmitted(): void
    {
        $count = count($this->submitted);

        Assert::assertSame(0, $count, "Expected no submission, got {$count} request(s).");
    }

    public function assertSubmittedCount(int $count): void
    {
        Assert::assertCount($count, $this->submitted, 'Unexpected number of submitted requests.');
    }

    /**
     * The next request that passes the validation fails with this exception, and no document is made.
     */
    public function throwOnNextSubmit(ESignatureException $exception): void
    {
        $this->nextException = $exception;
        $this->nextUnknownCreates = null;
    }

    /**
     * The next submission gets no answer.
     *
     * @param  bool  $created  whether the document was made anyway, which resume() then offers as a candidate
     */
    public function unknownOutcomeOnNextSubmit(bool $created = true): void
    {
        $this->nextUnknownCreates = $created;
        $this->nextException = null;
    }

    /**
     * @param  ?string  $signerId  as find() reports it; null signs for everyone who has not answered
     */
    public function markSigned(RequestReference $reference, ?string $signerId = null): void
    {
        $this->answer($reference, $signerId, SignerStatus::Signed);
    }

    public function markDeclined(RequestReference $reference, string $signerId, ?string $reason = null): void
    {
        $this->answer($reference, $signerId, SignerStatus::Declined, $reason);
    }

    /**
     * What the next submission runs into, without using it up.
     *
     * An exception, or whether a submission without answer makes a document.
     *
     * @phpstan-return array{?ESignatureException, ?bool}
     *
     * @internal
     */
    public function nextOutcome(): array
    {
        return [$this->nextException, $this->nextUnknownCreates];
    }

    /** @internal */
    public function clearNextOutcome(): void
    {
        $this->nextException = null;
        $this->nextUnknownCreates = null;
    }

    /** @internal */
    public function recordSubmission(SignatureRequest $request, string $connection): void
    {
        $this->submitted[] = [$request, $connection];
    }

    /**
     * Makes the document of a request, as the provider would.
     *
     * @internal
     */
    public function store(SignatureRequest $request, RequestReference $reference): RemoteRequest
    {
        $signers = [];

        foreach ($request->signers as $position => $signer) {
            $id = 'signer-'.($position + 1);
            $signers[] = new SignerState(
                id: $id,
                name: $signer->name,
                // A provider gives no email back for a signer by phone.
                email: $this->signsByPhone($signer) ? null : $signer->email,
                role: $signer->role,
                status: SignerStatus::Pending,
                signingUrl: $this->signsByLink($signer) ? "https://example.test/sign/{$reference->id}/{$id}" : null,
            );
        }

        $this->requests[$reference->connection][$reference->id] = $request;

        return $this->documents[$reference->connection][$reference->id] = new RemoteRequest(
            $reference,
            $request->title,
            Status::Pending,
            null,
            count($signers),
            0,
            0,
            $signers,
            Date::now()->toDateTimeImmutable(),
            $request->expiresAt,
        );
    }

    /**
     * @throws RequestNotFound
     *
     * @internal
     */
    public function document(RequestReference $reference): RemoteRequest
    {
        return $this->documents[$reference->connection][$reference->id]
            ?? throw new RequestNotFound('The request was not found.', $reference);
    }

    /**
     * The request a stored document was made from, which keeps the channel of each signer.
     *
     * @internal
     */
    public function requestOf(RequestReference $reference): SignatureRequest
    {
        return $this->requests[$reference->connection][$reference->id];
    }

    /**
     * @return list<RemoteRequest>
     *
     * @internal
     */
    public function documentsOf(string $connection): array
    {
        return array_values($this->documents[$connection] ?? []);
    }

    /**
     * Whether the signer gets a link to hand over, and no message from the provider.
     *
     * @internal
     */
    public function signsByLink(Signer $signer): bool
    {
        return $signer->channel === DeliveryChannel::Link
            || ($signer->channel === null && trim((string) $signer->email) === '' && trim((string) $signer->phone) === '');
    }

    /**
     * Whether the provider would send the signer a message by phone.
     *
     * @internal
     */
    public function signsByPhone(Signer $signer): bool
    {
        return $signer->channel === DeliveryChannel::WhatsApp || $signer->channel === DeliveryChannel::Sms;
    }

    private function answer(RequestReference $reference, ?string $signerId, SignerStatus $answer, ?string $reason = null): void
    {
        $document = $this->document($reference);
        $now = Date::now()->toDateTimeImmutable();
        $found = false;
        $signers = [];

        foreach ($document->signers as $signer) {
            $answered = $signer->status === SignerStatus::Signed || $signer->status === SignerStatus::Declined;
            $named = $signer->id === $signerId;
            $found = $found || $named;

            if ($named && $answered && $signer->status !== $answer) {
                throw new InvalidArgumentException("The signer \"{$signer->id}\" has already answered.");
            }

            $signers[] = $answered || ($signerId !== null && ! $named) ? $signer : new SignerState(
                id: $signer->id,
                name: $signer->name,
                email: $signer->email,
                role: $signer->role,
                status: $answer,
                signingUrl: $signer->signingUrl,
                signedAt: $answer === SignerStatus::Signed ? $now : null,
                declinedAt: $answer === SignerStatus::Declined ? $now : null,
                declineReason: $reason,
            );
        }

        if ($signerId !== null && ! $found) {
            throw new InvalidArgumentException("The request has no signer \"{$signerId}\".");
        }

        $signed = count(array_filter($signers, static fn (SignerState $state): bool => $state->status === SignerStatus::Signed));
        $declined = count(array_filter($signers, static fn (SignerState $state): bool => $state->status === SignerStatus::Declined));

        $this->documents[$reference->connection][$reference->id] = new RemoteRequest(
            $document->reference,
            $document->title,
            match (true) {
                $signers !== [] && $signed === count($signers) => Status::Completed,
                $declined > 0 => Status::Declined,
                default => Status::Pending,
            },
            null,
            $document->signerCount,
            $signed,
            $declined,
            $signers,
            $document->createdAt,
            $document->expiresAt,
        );
    }
}
