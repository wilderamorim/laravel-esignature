<?php

declare(strict_types=1);

use ElePHPant\ESignature\Tests\Docs\MarkdownPage;
use ElePHPant\ESignature\Tests\Docs\PageRunner;
use ElePHPant\ESignature\Tests\Docs\Pages;
use PHPUnit\Framework\ExpectationFailedException;

test('the examples of a page run and print what it shows', function (string $path): void {
    $page = MarkdownPage::fromFile(Pages::ROOT.'/'.$path);

    $page->check(PageRunner::run(...));
})->with(fn (): array => Pages::all());

test('only pages that say why have code that is not run', function (): void {
    $skipped = array_values(array_filter(
        Pages::all(),
        static fn (string $path): bool => MarkdownPage::fromFile(Pages::ROOT.'/'.$path)->skipped() !== [],
    ));

    // A page enters this list only when an example of it cannot run here.
    // README.md shows the planned API: drop it from the list when the classes exist (Story 4.1 at the latest).
    expect($skipped)->toBe(['README.md']);
});

test('an example that prints what the page shows passes', function (): void {
    $page = new MarkdownPage(
        "<!-- php\n\$name = 'Ann';\n-->\n\n```php\nuse Illuminate\\Support\\Str;\n\n\$upper = Str::upper(\$name);\n```\n\n"
        ."```php\nuse Illuminate\\Support\\Str;\n\necho json_encode(['name' => Str::lower(\$upper), 'app' => app()->environment() !== '']);\n```\n\n"
        ."```json\n{\n  \"name\": \"ann\",\n  \"app\": true\n}\n```\n",
        'page.md',
    );

    expect($page->hasCode())->toBeTrue();

    $page->check(PageRunner::run(...));
});

test('an output that changed fails', function (): void {
    $page = new MarkdownPage("```php\necho 'A';\n```\n\n```text\nB\n```\n", 'changed.md');

    expect(fn () => $page->check(PageRunner::run(...)))->toThrow(ExpectationFailedException::class, 'changed.md:5');
});

test('a block fenced with tildes is run and compared too', function (): void {
    $page = new MarkdownPage("~~~php\necho 1;\n~~~  \n\n~~~text\n2\n~~~\n", 'tildes.md');

    expect(fn () => $page->check(PageRunner::run(...)))->toThrow(ExpectationFailedException::class, 'tildes.md:5');
});

test('integers too large for PHP are still told apart', function (): void {
    $page = new MarkdownPage(
        "```php\necho '{\"id\": 9223372036854775809}';\n```\n\n```json\n{\"id\": 9223372036854775808}\n```\n",
        'large.md',
    );

    expect(fn () => $page->check(PageRunner::run(...)))->toThrow(ExpectationFailedException::class, 'large.md:5');
});

test('an example that does not run fails', function (): void {
    $page = new MarkdownPage("```php\nnot_a_function();\n```\n", 'broken.md');

    expect(fn () => $page->check(PageRunner::run(...)))->toThrow(RuntimeException::class, 'not_a_function');
});

/** A request to an example address, written the way a page would write it. */
function exampleRequest(): string
{
    return <<<'PHP'
        use Saloon\Enums\Method;
        use Saloon\Http\Connector;
        use Saloon\Http\Request;

        $connector = new class extends Connector
        {
            public function resolveBaseUrl(): string
            {
                return 'https://api.example.com';
            }
        };
        $request = new class extends Request
        {
            protected Method $method = Method::GET;

            public function resolveEndpoint(): string
            {
                return '/';
            }
        };

        echo $connector->send($request)->body();
        PHP;
}

test('an example cannot send a request', function (): void {
    $page = new MarkdownPage("```php\n".exampleRequest()."\n```\n", 'request.md');

    expect(fn () => $page->check(PageRunner::run(...)))->toThrow(RuntimeException::class, 'StrayRequestException');
});

test('an example with a faked response shows it', function (): void {
    $fake = "<!-- php\nuse Saloon\\Http\\Faking\\MockClient;\nuse Saloon\\Http\\Faking\\MockResponse;\n\n"
        ."MockClient::global([MockResponse::make(['name' => 'Ann'])]);\n-->\n\n";
    $page = new MarkdownPage(
        $fake."```php\n".exampleRequest()."\n```\n\n```json\n{\"name\": \"Ann\"}\n```\n",
        'faked.md',
    );

    $page->check(PageRunner::run(...));
});

test('a block marked with a reason is not run', function (): void {
    $page = new MarkdownPage("<!-- no-test: needs a real account -->\n```php\nnot_a_function();\n```\n", 'skipped.md');

    expect($page->hasCode())->toBeFalse()
        ->and($page->skipped())->toBe(['needs a real account']);
});

test('a block cannot be skipped without a reason', function (): void {
    new MarkdownPage("<!-- no-test: -->\n```php\n```\n", 'silent.md');
})->throws(ExpectationFailedException::class, 'without a reason');
