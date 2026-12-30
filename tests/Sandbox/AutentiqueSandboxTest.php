<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Tests\TestCase;
use Saloon\Config;
use Saloon\Http\Faking\MockClient;

/*
 * Creates one document in the Autentique sandbox. Run by hand, never in CI:
 *
 *   AUTENTIQUE_TOKEN=... vendor/bin/pest --group=sandbox
 *
 * The signer has a name only, so nobody is notified.
 */

uses(TestCase::class);

test('the sandbox accepts a submission', function (): void {
    $token = (string) getenv('AUTENTIQUE_TOKEN');

    // Lets this one request through; the rest of the run keeps refusing requests without a mock.
    MockClient::destroyGlobal();
    Config::clearGlobalMiddleware();

    $driver = new AutentiqueDriver('sandbox', ['token' => $token, 'sandbox' => true]);
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    try {
        $submission = $driver->submit(SignatureRequest::make('Sandbox check '.date('YmdHis'))
            ->document(Document::fromContents($pdf, 'sandbox-check.pdf'))
            ->signer(new Signer(name: 'Sandbox Signer')));
    } finally {
        Config::preventStrayRequests();
    }

    expect($submission->completed)->toBeTrue()
        ->and($submission->remoteId)->not->toBeNull()
        ->and($submission->remote?->status)->toBe(Status::Pending)
        ->and($submission->remote?->signerCount)->toBe(1)
        ->and($submission->remote?->signers[0]->signingUrl)->not->toBeNull();
})->group('sandbox')->skip(! getenv('AUTENTIQUE_TOKEN'), 'Set AUTENTIQUE_TOKEN to run against the sandbox.');
