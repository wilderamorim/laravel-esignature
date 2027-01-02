<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use DateTimeZone;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The settings of one D4Sign connection, each validated when it is read.
 *
 * @internal
 */
final readonly class D4SignSettings
{
    private const SANDBOX_ADDRESS = 'https://sandbox.d4sign.com.br/api/v1';

    /** As D4Sign documents it. The package was not tested against it. */
    private const PRODUCTION_ADDRESS = 'https://secure.d4sign.com.br/api/v1';

    /** A key goes in the query string: no space or line break belongs to one. */
    private const KEY = '/^[^\s\x00-\x1F\x7F]+$/D';

    /** Goes in the last segment of the webhook address as it is. */
    private const SECRET = '/^[A-Za-z0-9._~-]+$/D';

    /** A wrapper that no dump opens: the settings hold the keys and the webhook secrets. */
    private SensitiveParameterValue $config;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private string $connection,
        #[SensitiveParameter]
        array $config,
    ) {
        $this->config = new SensitiveParameterValue($config);
    }

    /** Every request needs the whole connection to be valid, also the settings that it does not use. */
    public function connector(): D4SignConnector
    {
        $this->safe();
        $this->webhookUrl();

        return new D4SignConnector(
            $this->sandbox() ? self::SANDBOX_ADDRESS : self::PRODUCTION_ADDRESS,
            $this->tokenApi(),
            $this->cryptKey(),
            $this->positive('timeout', 60),
            $this->positive('connect_timeout', 10),
        );
    }

    /** With no default: a document created in production is real and may be billed. */
    public function sandbox(): bool
    {
        $value = $this->get('sandbox');

        // filter_var() reads null and "" as false, which here would mean production.
        $sandbox = $value === null || (is_string($value) && trim($value) === '')
            ? null
            : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $sandbox ?? throw $this->invalid('sandbox', 'Set it to true or false.');
    }

    /** The id of the safe that receives the documents. It goes in the path of a URL. */
    public function safe(): string
    {
        $safe = $this->get('safe');

        return is_string($safe) && preg_match('/^[A-Za-z0-9-]+$/D', $safe) === 1
            ? $safe
            : throw $this->invalid('safe', 'Set it to the id of a safe.');
    }

    /** Null without one. The secret is added to its path, so it cannot have a query string or a fragment. */
    public function webhookUrl(): ?string
    {
        $webhook = $this->get('webhook');
        $url = is_array($webhook) ? $webhook['url'] ?? null : null;

        if ($url === null || $url === '') {
            return null;
        }

        return is_string($url) && strpbrk($url, '?#') === false
            ? $url
            : throw $this->invalid('webhook.url', 'It cannot have a query string or a fragment.');
    }

    /** The address registered on each document: the webhook url, with the secret as its last segment. */
    public function webhookAddress(): ?string
    {
        $url = $this->webhookUrl();
        $webhook = $this->get('webhook');
        $secret = is_array($webhook) ? $webhook['secret'] ?? null : null;

        if ($url === null || $secret === null || $secret === '') {
            return $url;
        }

        // "." and ".." would not stay as the last segment of the address.
        return is_string($secret) && preg_match(self::SECRET, $secret) === 1 && ! in_array($secret, ['.', '..'], true)
            ? rtrim($url, '/').'/'.$secret
            : throw $this->invalid('webhook.secret', 'It takes only letters, digits, ".", "_", "~" and "-".');
    }

    /** Null without one. */
    public function folder(): ?string
    {
        $folder = $this->get('folder');

        if ($folder === null || $folder === '') {
            return null;
        }

        return is_string($folder) && preg_match('/^[A-Za-z0-9-]+$/D', $folder) === 1
            ? $folder
            : throw $this->invalid('folder', 'Set it to the id of a folder.');
    }

    /** The one of the date of the deadline. */
    public function timezone(): DateTimeZone
    {
        $timezone = $this->get('timezone') ?? 'America/Sao_Paulo';

        return is_string($timezone) && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? new DateTimeZone($timezone)
            : throw $this->invalid('timezone', 'Set it to the name of a time zone.');
    }

    public function maxFileBytes(): int
    {
        return (int) $this->positive('max_file_bytes', 20 * 1024 * 1024);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['connection' => $this->connection, 'config' => '********'];
    }

    private function tokenApi(): SensitiveParameterValue
    {
        return $this->key('token_api', $this->get('token_api'));
    }

    private function cryptKey(): ?SensitiveParameterValue
    {
        $key = $this->get('crypt_key');

        return $key === null || $key === '' ? null : $this->key('crypt_key', $key);
    }

    private function key(string $name, #[SensitiveParameter] mixed $value): SensitiveParameterValue
    {
        return is_string($value) && preg_match(self::KEY, $value) === 1
            ? new SensitiveParameterValue($value)
            : throw $this->invalid($name, 'It is missing or has spaces or line breaks.');
    }

    private function positive(string $name, int $default): float
    {
        $value = $this->get($name) ?? $default;

        return is_numeric($value) && $value > 0
            ? (float) $value
            : throw $this->invalid($name, 'It has to be a positive number.');
    }

    private function get(string $name): mixed
    {
        /** @var array<string, mixed> $config */
        $config = $this->config->getValue();

        return $config[$name] ?? null;
    }

    /** The message never shows the value of a setting. */
    private function invalid(string $name, string $reason): InvalidConfiguration
    {
        return new InvalidConfiguration("The \"{$name}\" of the D4Sign connection is not valid. {$reason}", $this->connection);
    }
}
