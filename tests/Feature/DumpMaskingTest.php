<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use Symfony\Component\Process\Process;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

/** What VarDumper, behind dump() and dd(), shows of a value. */
function cloned(mixed $value): string
{
    return (string) (new CliDumper)->dump((new VarCloner)->cloneVar($value)->withMaxDepth(20), true);
}

const SIGNER_SECRETS = ['Ann Doe', 'ann@example.com', '+5511900000000', '12345678909'];

function secretSigner(): Signer
{
    return new Signer(name: 'Ann Doe', email: 'ann@example.com', phone: '+5511900000000', cpf: '12345678909');
}

test('a signer is masked', function (): void {
    $text = cloned(secretSigner());

    assertHidden($text, SIGNER_SECRETS);
    expect($text)->toContain(Signer::class, '********', 'role');
});

test('a signer state is masked', function (): void {
    $text = cloned(remoteRequest()->signers[0]);

    assertHidden($text, ['Ann Doe', 'ann@example.com', 'https://example.test/sign/secret', 'I changed my mind']);
    expect($text)->toContain('signer-1', '********');
});

test('a remote request is masked, with its signers', function (): void {
    $text = cloned(remoteRequest());

    assertHidden($text, ['raw-secret', 'Ann Doe', 'ann@example.com', 'https://example.test/sign/secret', 'I changed my mind']);
    expect($text)->toContain('remote-1', 'signer-1');
});

test('the contents of a document are masked', function (): void {
    $text = cloned(Document::fromContents('%PDF-secret-contents', 'contract.pdf'));

    assertHidden($text, ['%PDF-secret-contents']);
    expect($text)->toContain('contract.pdf', '********');
});

test('nothing shows through the objects that hold them', function (): void {
    $request = SignatureRequest::make('Contract')
        ->document(Document::fromContents('%PDF-secret-contents', 'contract.pdf'))
        ->signer(secretSigner());

    assertHidden(cloned([$request, submission(remote: remoteRequest())]), [
        ...SIGNER_SECRETS, '%PDF-secret-contents', 'raw-secret', 'https://example.test/sign/secret', 'I changed my mind',
    ]);
});

test('dump() and dd() of a Laravel application are masked', function (string $helper, string|false $format): void {
    // A process of its own: dd() ends it. Without VAR_DUMPER_FORMAT, which is how an application runs, Laravel builds
    // the cloner of these helpers before any package provider.
    $process = new Process(
        [PHP_BINARY, __DIR__.'/../Docs/run-page.php', __DIR__.'/../Fixtures/dump-secrets.php'],
        env: ['DUMP_WITH' => $helper, 'VAR_DUMPER_FORMAT' => $format],
    );
    $process->run();
    $text = $process->getOutput();

    expect($process->getExitCode())->toBe($helper === 'dd' ? 1 : 0)
        ->and($text)->toContain('contract.pdf', '********');
    assertHidden($text, [...SIGNER_SECRETS, '%PDF-secret-contents']);
})->with(['dump', 'dd'])->with(['cloner of Laravel' => false, 'cloner of VarDumper' => 'cli']);

test('dump() of a web request of a Laravel application is masked', function (): void {
    $process = new Process([PHP_BINARY, __DIR__.'/../Fixtures/dump-secrets-html.php'], env: ['VAR_DUMPER_FORMAT' => false]);
    $process->mustRun();
    $text = $process->getOutput();

    expect($text)->toContain('<pre', 'contract.pdf', '********');
    assertHidden($text, [...SIGNER_SECRETS, '%PDF-secret-contents']);
});
