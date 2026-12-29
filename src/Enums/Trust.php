<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Enums;

/** How far the content of a webhook event can be trusted. */
enum Trust: string
{
    case Payload = 'payload';
    case DocumentOnly = 'document_only';
    case SharedSecret = 'shared_secret';
    case Unverified = 'unverified';
}
