<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use SensitiveParameter;

/** @internal Guzzle writes each chunk here during the transfer, even when Content-Length is missing. */
final class DownloadBuffer implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;

    private bool $exceeded = false;

    /** @phpstan-var array{int, string, string}|null */
    private ?array $errorResponse = null;

    public function __construct(public readonly int $maxBytes)
    {
        $this->stream = Utils::streamFor();
    }

    public function checkHeaders(#[SensitiveParameter] ResponseInterface $response): void
    {
        // A transport may report Early Hints before the final response.
        if ($response->getStatusCode() < 200) {
            return;
        }

        // An oversized error page must not hide a refusal or the time to wait before the next read.
        if ($response->getStatusCode() !== 200) {
            $this->errorResponse = [$response->getStatusCode(), '', $response->getHeaderLine('Retry-After')];
            $this->close();

            throw new RuntimeException('No file to download.');
        }

        $length = $response->getHeaderLine('Content-Length');

        if (ctype_digit($length) && $length > $this->maxBytes) {
            $this->abort();
        }
    }

    /** @param string $string */
    public function write(#[SensitiveParameter] $string): int
    {
        if (strlen($string) > $this->maxBytes - $this->stream->tell()) {
            $this->abort();
        }

        return $this->stream->write($string);
    }

    /** @phpstan-return array{int, string, string}|null */
    public function errorResponse(): ?array
    {
        return $this->errorResponse;
    }

    public function exceeded(): bool
    {
        return $this->exceeded;
    }

    private function abort(): never
    {
        // The transport can wrap the exception or return a partial response. Keep the reason either way.
        $this->exceeded = true;
        $this->close();

        throw new RuntimeException('Download limit exceeded.');
    }
}
