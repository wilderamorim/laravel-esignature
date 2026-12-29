<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Enums;

enum SignerStatus: string
{
    case Pending = 'pending';
    case Viewed = 'viewed';
    case Signed = 'signed';
    case Declined = 'declined';
    case Unknown = 'unknown';
}
