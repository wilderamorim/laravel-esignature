<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Contracts\Capabilities;

use ElePHPant\ESignature\Data\WebhookResult;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use Illuminate\Http\Request;

/** A driver that reads the webhooks of its provider. */
interface ReceivesWebhooks
{
    /**
     * Verifies the raw body and normalizes it. Dispatching the events is left to the caller.
     *
     * @throws InvalidWebhook
     */
    public function handleWebhook(Request $request): WebhookResult;
}
