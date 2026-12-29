<?php

declare(strict_types=1);

use ElePHPant\ESignature\Tests\Docs\EmailAddresses;
use ElePHPant\ESignature\Tests\Docs\Pages;

test('the documentation and the tests only use example addresses', function (): void {
    $paths = ['README.md', ...Pages::files(Pages::ROOT, 'docs'), ...Pages::files(Pages::ROOT, 'tests')];
    $real = [];

    foreach ($paths as $path) {
        foreach (EmailAddresses::real((string) file_get_contents(Pages::ROOT.'/'.$path)) as $address) {
            $real[] = "{$path}: {$address}";
        }
    }

    expect($real)->toBe([]);
});

test('an address of another domain is refused', function (): void {
    // Joined here so that this file does not hold the addresses it refuses.
    $at = '@';
    $text = "ann{$at}example.com bob{$at}mail.example.org cid{$at}example.net dee{$at}app.test "
        ."eve{$at}gmail.com fay{$at}myexample.com gil{$at}example.com.br";

    expect(EmailAddresses::real($text))->toBe(["eve{$at}gmail.com", "fay{$at}myexample.com", "gil{$at}example.com.br"]);
});
