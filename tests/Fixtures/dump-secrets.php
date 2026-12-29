<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\Signer;

$values = [
    new Signer(name: 'Ann Doe', email: 'ann@example.com', phone: '+5511900000000', cpf: '12345678909'),
    Document::fromContents('%PDF-secret-contents', 'contract.pdf'),
];

// DUMP_WITH says which of the two helpers of Laravel to call.
getenv('DUMP_WITH') === 'dd' ? dd(...$values) : dump(...$values);
