<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use Closure;
use ElePHPant\ESignature\Exceptions\DownloadTooLarge;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use GuzzleHttp\Psr7\Utils;
use Saloon\Exceptions\NoMockResponseFoundException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Response;
use Throwable;

/**
 * Sends a read once and gives what was answered, keeping the failures of the HTTP layer inside.
 *
 * @internal
 */
final readonly class ResponseReader
{
    public function __construct(private string $connection) {}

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

        throw new ProviderUnavailable('Autentique did not answer.', null, $this->connection);
    }
}
