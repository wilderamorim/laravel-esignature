<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Enums;

enum Status: string
{
    case Draft = 'draft';
    case Processing = 'processing';
    case Pending = 'pending';
    case Completed = 'completed';
    case PartiallyCompleted = 'partially_completed';
    case Declined = 'declined';
    case Canceled = 'canceled';
    case Expired = 'expired';
    case Unknown = 'unknown';
}
