<?php

declare(strict_types=1);

use ElePHPant\ESignature\Tests\Docs\CodeBlocks;
use ElePHPant\ESignature\Tests\Docs\Pages;

test('both languages have the same pages', function (): void {
    ['en' => $english, 'pt' => $portuguese] = Pages::byLanguage();

    expect($english)->not->toBeEmpty()->toBe($portuguese);
});

test('both languages have the same code blocks', function (): void {
    foreach (Pages::byLanguage()['en'] as $path) {
        $portuguese = 'docs/pt/'.substr($path, strlen('docs/'));

        expect(CodeBlocks::of((string) file_get_contents(Pages::ROOT.'/'.$portuguese)))
            ->toBe(CodeBlocks::of((string) file_get_contents(Pages::ROOT.'/'.$path)), $portuguese);
    }
});

test('a changed block is seen, and the deeper path of an included file is not a change', function (): void {
    $english = "```php\necho 1;\n```\n\n<<< ../../config/esignature.php\n";

    expect(CodeBlocks::of("Texto.\n\n```php\necho 1;\n```\n\n<<< ../../../config/esignature.php\n"))
        ->toBe(CodeBlocks::of($english))
        ->and(CodeBlocks::of("```php\necho 2;\n```\n\n<<< ../../../config/esignature.php\n"))
        ->not->toBe(CodeBlocks::of($english));
});

test('a change inside a block fenced with tildes is seen', function (): void {
    $one = CodeBlocks::of("~~~php\necho 1;\n~~~\n");

    expect($one)->toHaveCount(1)
        ->and(CodeBlocks::of("~~~php\necho 2;\n~~~\n"))->not->toBe($one);
});
