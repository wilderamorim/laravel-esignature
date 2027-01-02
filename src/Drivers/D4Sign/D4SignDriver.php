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
 * D4Sign, which in this version only reads a document. The settings are read when they are needed.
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
        throw $this->unsupported('validate');
    }

    public function submit(SignatureRequest $request): Submission
    {
        throw $this->unsupported('submit');
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        throw $this->unsupported('resume');
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        // The id is looked up in the account of this connection, whatever connection the reference names.
        $reference = new RequestReference($this->connection, $reference->id);
        $client = new Client($this->settings->connector(), new ErrorMapper($this->connection));

        return (new ResponseMapper)->map($client->document($reference), $this->connection);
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

    private function unsupported(string $operation): UnsupportedFeature
    {
        return new UnsupportedFeature(
            "The D4Sign driver does not support {$operation}() yet.",
            $operation,
            $this->connection,
        );
    }
}
