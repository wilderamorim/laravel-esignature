<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Contracts\DriverOptions;

/** What only D4Sign offers for a request. */
final readonly class D4SignOptions implements DriverOptions
{
    /**
     * @param  ?string  $safe  the safe of this request; null keeps the one of the connection
     * @param  ?string  $folder  a folder of the safe; documented by D4Sign and not tested
     * @param  bool  $foreign  true for signers without a Brazilian CPF, for the whole request
     */
    public function __construct(
        public ?string $safe = null,
        public ?string $folder = null,
        public bool $foreign = false,
    ) {}
}
