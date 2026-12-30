<?php

declare(strict_types=1);

use ElePHPant\ESignature\Build\Docs\Parts;
use ElePHPant\ESignature\Tests\Docs\Pages;
use ElePHPant\StructuredData\Validation\Validator;

test('the generated parts are up to date', function (): void {
    expect((new Parts(Pages::ROOT))->stale())->toBe([], 'Run "composer docs".');
});

test('every page of the site has valid structured data', function (): void {
    $site = json_decode((string) file_get_contents(Pages::ROOT.'/docs/parts/site.json'), true, flags: JSON_THROW_ON_ERROR);
    $pages = array_values(array_filter(Pages::all(), static fn (string $path): bool => str_starts_with($path, 'docs/')));

    expect($site)->toBeArray();

    /** @var array<string, string> $site */
    $described = array_map(static fn (string $path): string => 'docs/'.$path, array_keys($site));
    sort($described);

    expect($described)->toBe($pages);

    foreach ($site as $json) {
        expect((new Validator)->validateJson($json)->errors())->toBe([]);
    }
});

test('a guide page gets its own structured data, and a part nobody generates is removed', function (): void {
    $root = sys_get_temp_dir().'/esignature-parts-'.bin2hex(random_bytes(6));
    mkdir($root.'/docs/guide', 0o755, true);
    mkdir($root.'/docs/parts', 0o755, true);
    file_put_contents($root.'/docs/guide/requests.md', "---\ndescription: What a request holds.\n---\n\n# Requests\n");
    file_put_contents($root.'/docs/parts/old.md', 'old');
    $parts = new Parts($root);

    expect($parts->stale())->toBe(['site.json', 'en/capabilities.md', 'pt/capabilities.md', 'old.md']);

    $parts->write();

    expect($parts->stale())->toBe([])
        ->and(file_get_contents($root.'/docs/parts/site.json'))->toContain('guide/requests.md', 'TechArticle')
        ->and(is_file($root.'/docs/parts/old.md'))->toBeFalse();

    array_map(unlink(...), [
        $root.'/docs/guide/requests.md', $root.'/docs/parts/site.json',
        $root.'/docs/parts/en/capabilities.md', $root.'/docs/parts/pt/capabilities.md',
    ]);
    array_map(rmdir(...), [
        $root.'/docs/guide', $root.'/docs/parts/en', $root.'/docs/parts/pt', $root.'/docs/parts', $root.'/docs', $root,
    ]);
});
