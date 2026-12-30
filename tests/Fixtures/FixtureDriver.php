<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures;

use DateTimeImmutable;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use SensitiveParameter;

/**
 * A driver that records what it is asked and calls no provider.
 */
final class FixtureDriver implements Driver
{
    /** @var list<array{string, list<mixed>}> each call, with its arguments */
    public array $calls = [];

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $connection,
        #[SensitiveParameter]
        public readonly array $config = [],
    ) {}

    public function connection(): string
    {
        return $this->connection;
    }

    public function validate(SignatureRequest $request): void
    {
        $this->calls[] = ['validate', [$request]];

        // Off by default: a test that wants a driver that refuses something turns it on.
        if (($this->config['strict'] ?? false) === true && $request->documents === []) {
            throw new InvalidRequest('A request needs a document.', ['documents' => ['Add a document.']], $this->connection);
        }
    }

    public function submit(SignatureRequest $request): Submission
    {
        $this->calls[] = ['submit', [$request]];

        return new Submission('01JG00000000000000000000AA', $this->connection, $request->title, [], new DateTimeImmutable);
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        $this->calls[] = ['resume', [$submission, $request]];

        return $submission;
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        $this->calls[] = ['find', [$reference]];

        return new RemoteRequest($reference, null, Status::Pending, null, 0, 0, 0, [], null, null);
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        $this->calls[] = ['download', [$reference, $artifact]];

        return "%PDF- {$artifact->value} from {$this->connection}";
    }
}
