<?php

declare(strict_types=1);

use ElePHPant\ESignature\Build\Docs\Capabilities;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Tests\Docs\Pages;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;

test('the matrix says what each driver does, from the interfaces it implements', function (): void {
    $matrix = (new Capabilities(['Autentique' => AutentiqueDriver::class, 'Fixture' => FixtureDriver::class]))->markdown('en');

    expect($matrix)->toBe(<<<'MARKDOWN'
        | Operation | Autentique | Fixture |
        |---|---|---|
        | Validate a request | Yes | Yes |
        | Send a document for signature | Yes | Yes |
        | Resume an unanswered submission | Yes | Yes |
        | Read the state of a request | Yes | Yes |
        | Download the files | Yes | Yes |
        | Cancel a request (`CancelsRequests`) | No | No |
        | Receive webhooks (`ReceivesWebhooks`) | Yes | No |

        MARKDOWN);
});

test('every driver of the package is a column of the matrix', function (): void {
    $header = explode("\n", (new Capabilities)->markdown('pt'))[0];
    $folders = array_map(basename(...), glob(Pages::ROOT.'/src/Drivers/*', GLOB_ONLYDIR) ?: []);

    expect($header)->toBe('| Operação | '.implode(' | ', $folders).' |');
});

test('a matrix that is not up to date is seen', function (): void {
    foreach (['en', 'pt'] as $language) {
        expect(file_get_contents(Pages::ROOT."/docs/parts/{$language}/capabilities.md"))
            ->toBe((new Capabilities)->markdown($language), 'Run "composer docs".');
    }
});
