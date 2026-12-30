<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use ElePHPant\ESignature\Events\ProviderEvent;
use Symfony\Component\HttpFoundation\Response;

/**
 * The events of one verified webhook, in the order to dispatch them, and what to answer to the provider.
 */
final readonly class WebhookResult
{
    /**
     * @param  list<ProviderEvent>  $events
     */
    public function __construct(
        public array $events,
        public Response $response,
    ) {}
}
