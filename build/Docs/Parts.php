<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Build\Docs;

use RuntimeException;

/**
 * The parts of the documentation that are written from the code, by their path inside docs/parts.
 */
final readonly class Parts
{
    public function __construct(private string $root) {}

    /**
     * @return array<string, string>
     */
    public function files(): array
    {
        $capabilities = new Capabilities;

        return [
            'site.json' => (new Site($this->root))->json(),
            'en/capabilities.md' => $capabilities->markdown('en'),
            'pt/capabilities.md' => $capabilities->markdown('pt'),
        ];
    }

    /**
     * The files that are missing, changed or left over.
     *
     * @return list<string>
     */
    public function stale(): array
    {
        $files = $this->files();
        $stale = [];

        foreach ($files as $path => $contents) {
            $target = $this->root.'/docs/parts/'.$path;

            if (! is_file($target) || file_get_contents($target) !== $contents) {
                $stale[] = $path;
            }
        }

        return [...$stale, ...array_values(array_diff($this->written(), array_keys($files)))];
    }

    public function write(): void
    {
        $files = $this->files();

        foreach ($files as $path => $contents) {
            $target = $this->root.'/docs/parts/'.$path;

            if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0o755, true)) {
                throw new RuntimeException('Cannot create '.dirname($target));
            }

            if (file_put_contents($target, $contents) === false) {
                throw new RuntimeException('Cannot write '.$target);
            }
        }

        foreach (array_diff($this->written(), array_keys($files)) as $path) {
            unlink($this->root.'/docs/parts/'.$path);
        }
    }

    /**
     * @return list<string>
     */
    private function written(): array
    {
        $paths = [];

        foreach (glob($this->root.'/docs/parts/{*,*/*,*/*/*}', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                $paths[] = substr($file, strlen($this->root.'/docs/parts/'));
            }
        }

        return $paths;
    }
}
