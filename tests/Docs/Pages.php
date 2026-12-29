<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Docs;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The files people read, by their path in the repository.
 */
final class Pages
{
    public const ROOT = __DIR__.'/../..';

    /** What is installed or built, and so not written by hand. */
    private const IGNORED = ['node_modules', 'dist', 'cache'];

    /**
     * The Markdown pages: the README and the ones of the site.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $pages = array_filter(
            self::files(self::ROOT, 'docs'),
            static fn (string $path): bool => str_ends_with($path, '.md') && ! str_starts_with($path, 'docs/parts/'),
        );

        return ['README.md', ...array_values($pages)];
    }

    /**
     * The pages of the site in each language, with the path the English one has.
     *
     * @return array{en: list<string>, pt: list<string>}
     */
    public static function byLanguage(string $root = self::ROOT): array
    {
        $languages = ['en' => [], 'pt' => []];

        foreach (self::files($root, 'docs') as $path) {
            if (! str_ends_with($path, '.md') || str_starts_with($path, 'docs/parts/')) {
                continue;
            }

            if (str_starts_with($path, 'docs/pt/')) {
                $languages['pt'][] = 'docs/'.substr($path, strlen('docs/pt/'));
            } else {
                $languages['en'][] = $path;
            }
        }

        sort($languages['pt']);

        return $languages;
    }

    /**
     * Every file of a directory written by hand or generated into the repository.
     *
     * @return list<string>
     */
    public static function files(string $root, string $directory): array
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => ! $file->isDir() || ! in_array($file->getFilename(), self::IGNORED, true),
        ));
        $paths = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            $paths[] = substr($file->getPathname(), strlen($root) + 1);
        }

        sort($paths);

        return $paths;
    }
}
