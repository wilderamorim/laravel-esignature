<?php

declare(strict_types=1);

namespace ElePHPant\ESignature;

use Closure;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignDriver;
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use Illuminate\Contracts\Foundation\Application;
use SensitiveParameter;

/**
 * Makes the drivers of the connections, and sends each operation to the right one. No error of this class shows a
 * value read from the configuration.
 */
class ESignatureManager
{
    /** @var array<string, Driver> */
    private array $connections = [];

    /** @phpstan-var array<string, Closure(Application, array<string, mixed>, string): Driver> */
    private array $factories = [];

    public function __construct(private readonly Application $app)
    {
        // The drivers of the package. Set here and not with extend(), which the fake overrides.
        foreach (['autentique' => AutentiqueDriver::class, 'd4sign' => D4SignDriver::class] as $driver => $class) {
            $this->factories[$driver] = static function (Application $app, #[SensitiveParameter] array $config, string $name) use ($class): Driver {
                /** @var array<string, mixed> $config */
                return new $class($name, $config);
            };
        }
    }

    /**
     * The driver of a connection of the configuration, made once for each name.
     *
     * @throws InvalidConfiguration
     */
    public function connection(?string $name = null): Driver
    {
        $resolved = $name ?? $this->defaultConnection();

        if (isset($this->connections[$resolved])) {
            return $this->connections[$resolved];
        }

        $config = $this->configuredConnections()[$resolved] ?? null;

        if (! is_array($config)) {
            throw new InvalidConfiguration(ucfirst($this->subject($name)).' is not configured.', $name);
        }

        /** @var array<string, mixed> $config */
        return $this->connections[$resolved] = $this->make($config, $resolved, $name);
    }

    /**
     * A driver from a configuration given at run time, such as the token of a tenant. It is never kept.
     *
     * Its name cannot be the one of a configured connection: resume(), find() and download() would take that name
     * from a submission or a reference and use the settings of the file.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidConfiguration
     */
    public function build(#[SensitiveParameter] array $config, string $name = 'on-demand'): Driver
    {
        if (array_key_exists($name, $this->configuredConnections())) {
            throw new InvalidConfiguration("The name \"{$name}\" belongs to a configured connection.", $name);
        }

        return $this->make($config, $name, $name);
    }

    /**
     * @phpstan-param  Closure(Application, array<string, mixed>, string): Driver  $factory
     */
    public function extend(string $driver, Closure $factory): static
    {
        $this->factories[$driver] = $factory;

        return $this;
    }

    public function validate(SignatureRequest $request): void
    {
        $this->connection()->validate($request);
    }

    public function submit(SignatureRequest $request): Submission
    {
        return $this->connection()->submit($request);
    }

    public function resume(Submission $submission, SignatureRequest $request): Submission
    {
        return $this->connection($submission->connection)->resume($submission, $request);
    }

    public function find(RequestReference $reference): RemoteRequest
    {
        return $this->connection($reference->connection)->find($reference);
    }

    public function download(RequestReference $reference, Artifact $artifact): string
    {
        return $this->connection($reference->connection)->download($reference, $artifact);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  ?string  $given  the name the caller wrote, which is the only one an error shows
     */
    private function make(#[SensitiveParameter] array $config, string $name, ?string $given): Driver
    {
        $driver = $config['driver'] ?? null;

        if (! is_string($driver) || $driver === '') {
            throw new InvalidConfiguration(ucfirst($this->subject($given)).' has no "driver".', $given);
        }

        $factory = $this->factories[$driver]
            ?? throw new InvalidConfiguration('The driver of '.$this->subject($given).' is not registered.', $given);

        return $factory($this->app, $config, $name);
    }

    /**
     * Read by key, because a dot in a name would reach inside a connection.
     *
     * @return array<mixed>
     */
    protected function configuredConnections(): array
    {
        $connections = $this->app->make('config')->get('esignature.connections');

        return is_array($connections) ? $connections : [];
    }

    protected function defaultConnection(): string
    {
        $default = $this->app->make('config')->get('esignature.default');

        return is_string($default) && $default !== ''
            ? $default
            : throw new InvalidConfiguration('Set "esignature.default" to the name of a connection.');
    }

    private function subject(?string $given): string
    {
        return $given === null ? 'the default connection' : "the connection \"{$given}\"";
    }
}
