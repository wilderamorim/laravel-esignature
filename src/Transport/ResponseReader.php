<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Transport;

use Closure;
use ElePHPant\ESignature\Exceptions\DownloadTooLarge;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use GuzzleHttp\Psr7\Utils;
use Saloon\Exceptions\NoMockResponseFoundException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Response;
use Saloon\Http\SoloRequest;
use Throwable;

/**
 * Sends a read once and gives what was answered, keeping the failures of the HTTP layer inside.
 *
 * @internal
 */
final readonly class ResponseReader
{
    /**
     * @param  string  $provider  the name of the provider in the messages
     */
    public function __construct(
        private string $provider,
        private string $connection,
    ) {}

    /**
     * Downloads the file of a request, keeping no more than the limit during the transfer.
     *
     * @phpstan-return array{int, string, mixed} the status, the file and the Retry-After header
     *
     * @throws ProviderUnavailable|DownloadTooLarge
     */
    public function download(SoloRequest $request, int $maxBytes): array
    {
        $buffer = new DownloadBuffer($maxBytes);
        $request->config()->merge(['sink' => $buffer, 'on_headers' => $buffer->checkHeaders(...)]);

        try {
            return $this->read(static fn (): Response => $request->send(), $buffer);
        } finally {
            $buffer->close();
        }
    }

    /**
     * @param  Closure(): Response  $send
     * @param  ?DownloadBuffer  $buffer  where a file is written, within its limit
     *
     * @phpstan-return array{int, string, mixed} the status, the body and the Retry-After header
     *
     * @throws ProviderUnavailable|DownloadTooLarge
     */
    public function read(Closure $send, ?DownloadBuffer $buffer = null): array
    {
        try {
            $response = $send();

            if ($buffer !== null) {
                $this->fill($buffer, $response);
            }

            return [$response->status(), $buffer?->getContents() ?? $response->body(), $response->header('Retry-After')];
        } catch (StrayRequestException|NoMockResponseFoundException $exception) {
            // Only raised in tests, before anything is sent.
            throw $exception;
        } catch (Throwable) {
            return $this->failed($buffer);
        }
    }

    private function fill(DownloadBuffer $buffer, Response $response): void
    {
        // Saloon mocks and custom senders can supply their own stream instead of writing to the sink.
        if ($response->getPsrResponse()->getBody() !== $buffer) {
            $buffer->checkHeaders($response->getPsrResponse());
            Utils::copyToStream($response->stream(), $buffer);
        }

        $buffer->rewind();
    }

    /**
     * @phpstan-return array{int, string, mixed} the error answer that the buffer saw before the failure
     */
    private function failed(?DownloadBuffer $buffer): array
    {
        $errorResponse = $buffer?->errorResponse();

        if ($errorResponse !== null) {
            return $errorResponse;
        }

        if ($buffer?->exceeded()) {
            throw new DownloadTooLarge(
                "The file exceeds the download limit of {$buffer->maxBytes} bytes (max_download_bytes).",
                $buffer->maxBytes,
                $this->connection,
            );
        }

        throw new ProviderUnavailable("{$this->provider} did not answer.", null, $this->connection);
    }
}
