<?php

declare(strict_types=1);

use ElePHPant\ESignature\Tests\Docs\Pages;

// The guide pages of version 0.1.
const GUIDE_PAGES = [
    'what-is-it', 'getting-started', 'choosing-a-provider',
    'requests', 'submitting', 'status-and-download', 'webhooks', 'errors',
    'capabilities', 'autentique',
    'configuration', 'testing', 'custom-driver', 'ai-assistants',
    'security', 'limitations',
];

test('every guide page exists in both languages', function (string $folder): void {
    $missing = array_filter(
        GUIDE_PAGES,
        static fn (string $page): bool => ! is_file(Pages::ROOT."/docs/{$folder}guide/{$page}.md"),
    );

    expect(array_values($missing))->toBe([]);
})->with(['english' => '', 'portuguese' => 'pt/']);

test('the home page exists in both languages', function (string $folder): void {
    expect(is_file(Pages::ROOT."/docs/{$folder}index.md"))->toBeTrue();
})->with(['english' => '', 'portuguese' => 'pt/']);

// The menu of both languages and llms.txt are built from the same calls.
test('the menu has every guide page and no other', function (): void {
    $config = (string) file_get_contents(Pages::ROOT.'/docs/.vitepress/config.mts');

    preg_match_all('~page\((?:text\.\w+|\'[^\']+\'), \'([a-z0-9-]+)\'\)~', $config, $matches);
    $listed = $matches[1];
    $written = array_map(
        static fn (string $file): string => basename($file, '.md'),
        glob(Pages::ROOT.'/docs/guide/*.md') ?: [],
    );

    expect($listed)->toEqualCanonicalizing(GUIDE_PAGES)
        ->and($written)->toEqualCanonicalizing(GUIDE_PAGES);
});
