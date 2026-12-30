<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique\Requests;

use Psr\Http\Message\RequestInterface;
use Saloon\Enums\Method;
use Saloon\Http\PendingRequest;
use Saloon\Http\SoloRequest;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A file at the address the API gave. That address downloads without authentication, so it is a secret, and no
 * token is sent to it.
 *
 * @internal
 */
final class DownloadFile extends SoloRequest
{
    protected Method $method = Method::GET;

    private readonly SensitiveParameterValue $url;

    public function __construct(
        #[SensitiveParameter]
        string $url,
        private readonly float $timeout,
        private readonly float $connectTimeout,
    ) {
        $this->url = new SensitiveParameterValue($url);
    }

    public function resolveEndpoint(): string
    {
        /** @var string $url */
        $url = $this->url->getValue();

        return $url;
    }

    /**
     * Sends the address exactly as the API gave it. Saloon rebuilds a query string, which would break a signed
     * address.
     */
    public function handlePsrRequest(RequestInterface $request, PendingRequest $pendingRequest): RequestInterface
    {
        return $request->withUri($pendingRequest->getFactoryCollection()->uriFactory->createUri($this->resolveEndpoint()));
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['url' => '********'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            // The address has to be the one the API gave.
            'allow_redirects' => false,
        ];
    }
}
