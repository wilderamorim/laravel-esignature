<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Enums;

enum DeliveryChannel: string
{
    case Email = 'email';
    case WhatsApp = 'whatsapp';
    case Sms = 'sms';
    case Link = 'link';
}
