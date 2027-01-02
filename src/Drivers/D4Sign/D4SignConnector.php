<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use Saloon\Contracts\Authenticator;
use Saloon\Http\Auth\MultiAuthenticator;
use Saloon\Http\Auth\QueryAuthenticator;
use Saloon\Http\Connector;
use SensitiveParameterValue;

/**
 * The API of D4Sign: the keys in the query string, no retry and no redirect. The URL of every request holds the keys,
 * so no exception of the HTTP layer may leave the Client.
 *
 * @internal
 */
final class D4SignConnector extends Connector
{
    public function __construct(
        private readonly string $endpoint,
        private readonly SensitiveParameterValue $tokenApi,
        private readonly ?SensitiveParameterValue $cryptKey,
        private readonly float $timeout,
        private readonly float $connectTimeout,
    ) {}

    public function resolveBaseUrl(): string
    {
        return $this->endpoint;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['endpoint' => $this->endpoint, 'tokenAPI' => '********', 'cryptKey' => '********'];
    }

    /** An authenticator and not defaultQuery(), which would keep the keys in the connector. */
    protected function defaultAuth(): Authenticator
    {
        $authenticators = [];

        foreach (['tokenAPI' => $this->tokenApi, 'cryptKey' => $this->cryptKey] as $parameter => $key) {
            if ($key !== null) {
                /** @var string $value */
                $value = $key->getValue();
                $authenticators[] = new QueryAuthenticator($parameter, $value);
            }
        }

        return new MultiAuthenticator(...$authenticators);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            // A redirect would send the keys and the document somewhere else.
            'allow_redirects' => false,
        ];
    }
}
