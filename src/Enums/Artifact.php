<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Enums;

enum Artifact: string
{
    case Original = 'original';
    case Signed = 'signed';
}
