<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use ElePHPant\ESignature\Exceptions\InvalidRequest;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;

/**
 * A file to be signed. Its contents are read only when asked for.
 */
final readonly class Document
{
    private function __construct(
        private string $source,
        private string $name,
        private string $path = '',
        private string $disk = '',
        private string $contents = '',
    ) {}

    public static function fromPath(string $path, ?string $name = null): self
    {
        return new self('path', $name ?? basename($path), path: $path);
    }

    public static function fromDisk(string $disk, string $path, ?string $name = null): self
    {
        return new self('disk', $name ?? basename($path), path: $path, disk: $disk);
    }

    public static function fromContents(string $contents, string $name): self
    {
        return new self('contents', $name, contents: $contents);
    }

    /** The file name sent to the provider. */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * @throws InvalidRequest when the file cannot be read
     */
    public function contents(): string
    {
        $contents = match ($this->source) {
            // The file can still go away after the checks: the warning would skip the InvalidRequest below.
            'path' => is_file($this->path) && is_readable($this->path) ? @file_get_contents($this->path) : false,
            'disk' => $this->fromStorage(),
            default => $this->contents,
        };

        return is_string($contents) ? $contents : throw $this->unreadable();
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'source' => $this->source,
            'name' => $this->name,
            'path' => $this->path,
            'disk' => $this->disk,
            'contents' => Mask::of($this->contents === '' ? null : $this->contents),
        ];
    }

    private function fromStorage(): ?string
    {
        try {
            return Storage::disk($this->disk)->get($this->path);
        } catch (FilesystemException) {
            // A disk configured to throw. The exception is not chained: it names the path.
            throw $this->unreadable();
        }
    }

    private function unreadable(): InvalidRequest
    {
        return new InvalidRequest(
            'The document could not be read.',
            ['document' => ['The file does not exist or cannot be read.']],
        );
    }
}
