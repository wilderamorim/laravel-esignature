<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Enums;

enum Role: string
{
    case Sign = 'sign';
    case Approve = 'approve';
    case Recognize = 'recognize';
    case Witness = 'witness';
    case AcknowledgeReceipt = 'acknowledge_receipt';
}
