<?php

declare(strict_types=1);

use ElePHPant\ESignature\Tests\Docs\Pages;

/**
 * The classes of a folder of src/ that a page has to name.
 *
 * @return list<string>
 */
function classNames(string $folder): array
{
    $names = array_map(
        static fn (string $file): string => basename($file, '.php'),
        glob(Pages::ROOT."/src/{$folder}/*.php") ?: [],
    );

    // The bases are not raised or dispatched by themselves.
    return array_values(array_diff($names, ['ESignatureException', 'BaseProviderEvent']));
}

/** The text of one page or more, in one language. */
function guide(string $folder, string ...$pages): string
{
    return implode("\n", array_map(
        static fn (string $page): string => (string) file_get_contents(Pages::ROOT."/docs/{$folder}guide/{$page}.md"),
        $pages,
    ));
}

test('the installation example includes every environment setting', function (string $path): void {
    preg_match_all("/env\('([A-Z_]+)'/", (string) file_get_contents(Pages::ROOT.'/config/esignature.php'), $settings);
    preg_match('/```ini\n(.*?)\n```/s', (string) file_get_contents(Pages::ROOT.'/'.$path), $block);
    preg_match_all('/^([A-Z_]+)=/m', $block[1] ?? '', $keys);

    // The README is read on GitHub and Packagist, so it shows D4Sign only with the release of 0.2.0.
    $expected = $path === 'README.md'
        ? array_values(array_filter($settings[1], static fn (string $name): bool => ! str_starts_with($name, 'D4SIGN_')))
        : $settings[1];

    expect($keys[1])->not->toBeEmpty()->toEqualCanonicalizing($expected);
})->with(['README.md', 'docs/guide/getting-started.md', 'docs/pt/guide/getting-started.md']);

test('every exception is in the errors page', function (string $folder): void {
    $page = guide($folder, 'errors');
    $missing = array_filter(classNames('Exceptions'), static fn (string $name): bool => ! str_contains($page, "`{$name}`"));

    expect(classNames('Exceptions'))->not->toBeEmpty()
        ->and(array_values($missing))->toBe([]);
})->with(['english' => '', 'portuguese' => 'pt/']);

test('every event is in the webhooks or the submitting page', function (string $folder): void {
    $pages = guide($folder, 'webhooks', 'submitting');
    $missing = array_filter(classNames('Events'), static fn (string $name): bool => ! str_contains($pages, "`{$name}`"));

    expect(classNames('Events'))->not->toBeEmpty()
        ->and(array_values($missing))->toBe([]);
})->with(['english' => '', 'portuguese' => 'pt/']);
