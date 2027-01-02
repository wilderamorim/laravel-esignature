<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Contracts\Capabilities;

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;

/** A driver whose provider cancels a request that was sent. */
interface CancelsRequests
{
    /** Cancels at the provider and returns the request as it is afterwards. */
    public function cancel(RequestReference $reference, ?string $reason = null): RemoteRequest;
}
