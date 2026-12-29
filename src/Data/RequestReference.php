<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

final readonly class RequestReference
{
    public function __construct(
        public string $connection,
        public string $id,
    ) {}
}
