<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Assert;

uses(TestCase::class);

function temporaryFile(string $contents): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'document');
    file_put_contents($path, $contents);

    return $path;
}

test('a document from a path is read only when asked', function (): void {
    $path = temporaryFile('first');
    $document = Document::fromPath($path);
    file_put_contents($path, 'second');

    expect($document->name())->toBe(basename($path))
        ->and($document->contents())->toBe('second')
        ->and(Document::fromPath($path, 'contract.pdf')->name())->toBe('contract.pdf');

    unlink($path);
});

test('a document from a disk is read only when asked', function (): void {
    Storage::fake('contracts');
    $document = Document::fromDisk('contracts', 'folder/contract.pdf');
    Storage::disk('contracts')->put('folder/contract.pdf', '%PDF-disk');

    expect($document->name())->toBe('contract.pdf')
        ->and($document->contents())->toBe('%PDF-disk')
        ->and(Document::fromDisk('contracts', 'folder/contract.pdf', 'other.pdf')->name())->toBe('other.pdf');
});

test('a document from a string keeps it', function (): void {
    $document = Document::fromContents('%PDF-string', 'contract.pdf');

    expect($document->name())->toBe('contract.pdf')
        ->and($document->contents())->toBe('%PDF-string');

    assertHidden(dumped($document), ['%PDF-string']);
});

test('a file that cannot be read is an invalid request', function (Document $document): void {
    Storage::fake('contracts');

    expect(fn (): string => $document->contents())->toThrow(InvalidRequest::class, 'could not be read');
})->with([
    'missing path' => [fn (): Document => Document::fromPath('/nowhere/contract.pdf')],
    'directory' => [fn (): Document => Document::fromPath(sys_get_temp_dir())],
    'missing on the disk' => [fn (): Document => Document::fromDisk('contracts', 'missing.pdf')],
]);

test('a disk that throws is an invalid request too, without the exception chained', function (): void {
    config()->set('filesystems.disks.strict', ['driver' => 'local', 'root' => sys_get_temp_dir(), 'throw' => true]);

    try {
        Document::fromDisk('strict', 'missing-'.bin2hex(random_bytes(4)).'.pdf')->contents();
        Assert::fail('Nothing was thrown.');
    } catch (InvalidRequest $exception) {
        expect($exception->getPrevious())->toBeNull()
            ->and($exception->errors)->toHaveKey('document');
    }
});
