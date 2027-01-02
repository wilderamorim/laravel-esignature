<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;
use SensitiveParameter;

/**
 * D4Sign, which sends a document in steps. It does not download yet.
 *
 * The settings are read when they are needed, so validate() works without the keys, as ESignature::fake() requires.
 */
final readonly class D4SignDriver implements Driver
{
    private D4SignSettings $settings;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private string $connection,
        #[SensitiveParameter]
        array $config,
    ) {
        $this->settings = new D4SignSettings($connection, $config);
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

        return $this->submitter($this->client())->submit($request, $contents);
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        $contents = $this->check($request);
        $client = $this->client();
        $resumer = new Resumer($this->connection, $this->settings, $client, $this->submitter($client));

        return $resumer->resume($submission, $request, $contents);
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        // The id is looked up in the account of this connection, whatever connection the reference names.
        $reference = new RequestReference($this->connection, $reference->id);

        return (new ResponseMapper)->map($this->client()->document($reference), $this->connection);
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        throw $this->unsupported('download');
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

    private function submitter(Client $client): Submitter
    {
        return new Submitter($this->connection, $this->settings, $client, new ErrorMapper($this->connection));
    }

    private function check(SignatureRequest $request): string
    {
        return (new RequestValidator($this->connection))->validate($request, $this->settings->maxFileBytes());
    }

    private function unsupported(string $operation): UnsupportedFeature
    {
        return new UnsupportedFeature(
            "The D4Sign driver does not support {$operation}() yet.",
            $operation,
            $this->connection,
        );
    }
}
