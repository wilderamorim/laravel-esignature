<?php

declare(strict_types=1);

use Saloon\Http\Connector;
use Saloon\Http\Request;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;

/*
 * The rules of the layout of src/. Pest reads the classes, so a rule about a folder that does not exist yet holds
 * until its first class does.
 */

$namespace = 'ElePHPant\ESignature';
$source = dirname(__DIR__, 2).'/src';

foreach (['Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Transport'] as $folder) {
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

// What the rule above does not see: global functions, the root alias of a facade and the container key of the logger.
test('src does not dump or log through a function, an alias or the container', function () use ($source): void {
    $functions = ['dd', 'dump', 'var_dump', 'logger', 'info', 'error_log'];
    $found = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        $tokens = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($file->getPathname())),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        foreach ($tokens as $position => $token) {
            $name = ltrim($token->text, '\\');
            $previous = $tokens[$position - 1] ?? null;
            $next = ($tokens[$position + 1] ?? null)?->text;

            // A method of the same name, or its declaration, is not the global function.
            $isFunction = $next === '(' && in_array(strtolower($name), $functions, true)
                && ! $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW]);
            $isAlias = $name === 'Log' && $next === '::';
            $isContainerKey = $token->is(T_CONSTANT_ENCAPSED_STRING) && trim($token->text, '\'"') === 'log';

            if ($isFunction || $isAlias || $isContainerKey) {
                $found[] = substr($file->getPathname(), strlen($source) + 1).': '.$token->text;
            }
        }
    }

    expect($found)->toBe([]);
});

/**
 * The classes of a folder of src/, by the name their path gives them.
 *
 * @return list<ReflectionClass<object>>
 */
function sourceClasses(string $folder): array
{
    $source = dirname(__DIR__, 2).'/src';

    if (! is_dir("{$source}/{$folder}")) {
        return [];
    }

    $classes = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$source}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = 'ElePHPant\ESignature\\'.str_replace('/', '\\', substr($file->getPathname(), strlen($source) + 1, -4));

        if ($file->getExtension() === 'php' && class_exists($name)) {
            $classes[] = new ReflectionClass($name);
        }
    }

    return $classes;
}

test('only the drivers, the transport and the testing helpers use Saloon', function () use ($namespace, $source): void {
    $entries = array_map(static fn (string $path): string => basename($path, '.php'), [
        ...(glob($source.'/*', GLOB_ONLYDIR) ?: []),
        ...(glob($source.'/*.php') ?: []),
    ]);

    foreach (array_diff($entries, ['Drivers', 'Testing', 'Transport']) as $entry) {
        expect("{$namespace}\\{$entry}")->not->toUse('Saloon');
    }

    expect($entries)->toBeArray();
});

arch('src does not use the HTTP client of Laravel')
    ->expect($namespace)
    ->not->toUse(['Illuminate\Http\Client', 'Illuminate\Support\Facades\Http'])
    ->ignoring(["{$namespace}\\Tests", "{$namespace}\\Build"]);

test('connectors and requests of the drivers and the transport neither retry nor throw by themselves', function (): void {
    $broken = [];

    foreach ([...sourceClasses('Drivers'), ...sourceClasses('Transport')] as $class) {
        if (! $class->isSubclassOf(Connector::class) && ! $class->isSubclassOf(Request::class)) {
            continue;
        }

        $defaults = $class->getDefaultProperties();

        if (($defaults['tries'] ?? null) !== null || ($defaults['retryInterval'] ?? null) !== null
            || preg_match('~\$this->(?:tries|retryInterval)\s*=~', (string) file_get_contents((string) $class->getFileName())) === 1) {
            $broken[] = $class->getName().' retries';
        }

        if (in_array(AlwaysThrowOnErrors::class, class_uses_recursive($class->getName()), true)) {
            $broken[] = $class->getName().' uses AlwaysThrowOnErrors';
        }
    }

    expect($broken)->toBe([]);
});

test('src does not call what throws, retries or dumps a request', function () use ($source): void {
    $found = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        preg_match_all('~->throw\(|toException\(|sendAndRetry\(|->debug~', (string) file_get_contents($file->getPathname()), $calls);

        foreach ($calls[0] as $call) {
            $found[] = substr($file->getPathname(), strlen($source) + 1).': '.$call;
        }
    }

    expect($found)->toBe([]);
});

test('no exception can be built with a previous throwable', function (): void {
    $broken = [];

    foreach (sourceClasses('Exceptions') as $class) {
        // The inherited constructor counts: the one of RuntimeException takes a previous Throwable.
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $types = $type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType ? $type->getTypes() : [$type];

            foreach ($types as $named) {
                if ($named instanceof ReflectionNamedType && is_a($named->getName(), Throwable::class, true)) {
                    $broken[] = $class->getName().'::$'.$parameter->getName();
                }
            }
        }
    }

    expect($broken)->toBe([]);
});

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
