<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use Saloon\Contracts\Authenticator;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The GraphQL API of Autentique: one address, a bearer token, no retry and no redirect.
 *
 * @internal
 */
final class AutentiqueConnector extends Connector
{
    /** A wrapper that no dump opens. */
    private readonly SensitiveParameterValue $token;

    public function __construct(
        private readonly string $endpoint,
        #[SensitiveParameter]
        string $token,
        private readonly float $timeout,
        private readonly float $connectTimeout,
    ) {
        $this->token = new SensitiveParameterValue($token);
    }

    public function resolveBaseUrl(): string
    {
        return $this->endpoint;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['endpoint' => $this->endpoint, 'token' => '********'];
    }

    protected function defaultAuth(): Authenticator
    {
        /** @var string $token */
        $token = $this->token->getValue();

        return new TokenAuthenticator($token);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            // A redirect would send the token and the document somewhere else.
            'allow_redirects' => false,
        ];
    }
}
