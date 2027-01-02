<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The settings of one Autentique connection, each validated when it is read.
 *
 * @internal
 */
final class AutentiqueSettings
{
    private const ENDPOINT = 'https://api.autentique.com.br/v2/graphql';

    private const MAX_FILE_BYTES = 5 * 1024 * 1024;

    private const MAX_DOWNLOAD_BYTES = 20 * 1024 * 1024;

    private const RECONCILE_SKEW = 300;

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

    /** With no default: a document created without the sandbox is real and may be billed. */
    public function sandbox(): bool
    {
        $value = $this->get('sandbox');

        // filter_var() reads null and "" as false, which here would mean a real document.
        $sandbox = $value === null || (is_string($value) && trim($value) === '')
            ? null
            : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $sandbox ?? throw $this->invalid('sandbox', 'Set it to true or false.');
    }

    public function connector(): AutentiqueConnector
    {
        $endpoint = $this->get('endpoint') ?? self::ENDPOINT;

        if (! is_string($endpoint) || preg_match('~^https://[^\s/?#]+~i', $endpoint) !== 1) {
            throw $this->invalid('endpoint', 'It has to be an https address.');
        }

        $token = $this->get('token');

        // A line break would be refused by the HTTP client only when sending, with the token in its message.
        if (! is_string($token) || preg_match('/^[^\s\x00-\x1F\x7F]+$/D', $token) !== 1) {
            throw $this->invalid('token', 'It is missing or has spaces or line breaks.');
        }

        return new AutentiqueConnector($endpoint, $token, $this->timeout(), $this->connectTimeout());
    }

    public function timeout(): float
    {
        return $this->positive('timeout', 60);
    }

    public function connectTimeout(): float
    {
        return $this->positive('connect_timeout', 10);
    }

    public function maxFileBytes(): int
    {
        return (int) $this->positive('max_file_bytes', self::MAX_FILE_BYTES);
    }

    public function maxDownloadBytes(): int
    {
        $limit = $this->get('max_download_bytes');

        if ($limit === null || $limit === '') {
            return self::MAX_DOWNLOAD_BYTES;
        }

        if (! $this->isPositiveInteger($limit)) {
            throw $this->invalid('max_download_bytes', 'It has to be a positive integer.');
        }

        return (int) $limit;
    }

    public function reconcileSkew(): int
    {
        $skew = $this->get('reconcile_skew') ?? self::RECONCILE_SKEW;

        if (! is_numeric($skew) || $skew < 0) {
            throw $this->invalid('reconcile_skew', 'It has to be zero or a positive number.');
        }

        return (int) $skew;
    }

    /** Not validated here: the WebhookHandler ignores what is not a secret. */
    public function webhookSecrets(): mixed
    {
        $webhook = $this->get('webhook');

        return is_array($webhook) ? $webhook['secrets'] ?? null : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['connection' => $this->connection, 'config' => '********'];
    }

    /**
     * @phpstan-assert-if-true int|string $value
     */
    private function isPositiveInteger(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    private function positive(string $key, int $default): float
    {
        $value = $this->get($key) ?? $default;

        return is_numeric($value) && $value > 0
            ? (float) $value
            : throw $this->invalid($key, 'It has to be a positive number.');
    }

    private function get(string $key): mixed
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
}
