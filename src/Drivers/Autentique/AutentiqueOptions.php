<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Contracts\DriverOptions;

/** What only Autentique offers for a request. */
final readonly class AutentiqueOptions implements DriverOptions
{
    public function __construct(
        public ?bool $refusable = null,       // null keeps the provider default
        public ?bool $stopOnRejected = null,  // the provider default is true
        public ?string $folderId = null,
    ) {}
}
