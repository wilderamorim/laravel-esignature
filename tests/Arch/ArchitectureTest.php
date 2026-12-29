<?php

declare(strict_types=1);

/*
 * The rules of the layout of src/. Pest reads the classes, so a rule about a folder that does not exist yet holds
 * until its first class does.
 */

$namespace = 'ElePHPant\ESignature';
$source = dirname(__DIR__, 2).'/src';

foreach (['Contracts', 'Data', 'Enums', 'Events', 'Exceptions'] as $folder) {
    arch("{$folder} does not use the drivers")
        ->expect("{$namespace}\\{$folder}")
        ->not->toUse("{$namespace}\\Drivers");
}

test('a driver does not use another driver', function () use ($namespace, $source): void {
    $drivers = array_map(basename(...), glob($source.'/Drivers/*', GLOB_ONLYDIR) ?: []);

    foreach ($drivers as $driver) {
        foreach (array_diff($drivers, [$driver]) as $other) {
            expect("{$namespace}\\Drivers\\{$driver}")->not->toUse("{$namespace}\\Drivers\\{$other}");
        }
    }

    // With fewer than two drivers there is no pair to compare.
    expect($drivers)->toBeArray();
});

test('src does not use the testing helpers, except the fake of the facade', function () use ($namespace, $source): void {
    // One expectation per entry of src/, because ignoring Testing as a whole would also hide it as a dependency.
    $entries = array_map(static fn (string $path): string => basename($path, '.php'), [
        ...(glob($source.'/*', GLOB_ONLYDIR) ?: []),
        ...(glob($source.'/*.php') ?: []),
    ]);

    foreach (array_diff($entries, ['Testing']) as $entry) {
        expect("{$namespace}\\{$entry}")
            ->not->toUse("{$namespace}\\Testing")
            ->ignoring("{$namespace}\\Facades\\ESignature");
    }

    expect($entries)->toBeArray();
});

arch('src does not dump or log')
    ->expect($namespace)
    ->not->toUse(['dd', 'dump', 'logger', 'Illuminate\Support\Facades\Log', 'Illuminate\Log', 'Psr\Log'])
    ->ignoring(["{$namespace}\\Tests", "{$namespace}\\Build"]);

test('every PHP file declares strict types', function (): void {
    $root = dirname(__DIR__, 2);
    $without = [];

    foreach (['src', 'config', 'routes', 'tests', 'build', 'bin'] as $directory) {
        if (! is_dir("{$root}/{$directory}")) {
            continue;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $isScript = $directory === 'bin';

            if (($isScript || $file->getExtension() === 'php')
                && preg_match('~^(?:#![^\n]*\n)?<\?php\s+(?:/\*.*?\*/\s*)?declare\(strict_types=1\);~s', (string) file_get_contents($file->getPathname())) !== 1) {
                $without[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    expect($without)->toBe([]);
});
