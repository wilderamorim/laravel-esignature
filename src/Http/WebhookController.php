<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Http;

use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\ESignatureManager;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The route of the package. It serves the connections of the configuration only.
 *
 * A listener that fails is not caught: the answer is 500 and the provider sends the webhook again.
 */
final class WebhookController
{
    public function __invoke(
        Request $request,
        ESignatureManager $manager,
        Repository $config,
        string $connection,
    ): SymfonyResponse {
        $connections = $config->get('esignature.connections');

        // Asked before the manager, which fails with an error for a name that is not configured.
        if (! is_array($connections) || ! array_key_exists($connection, $connections)) {
            return new Response('', 404);
        }

        $driver = $manager->connection($connection);

        if (! $driver instanceof ReceivesWebhooks) {
            return new Response('', 404);
        }

        try {
            $result = $driver->handleWebhook($request);
        } catch (InvalidWebhook) {
            return new Response('', 401);
        }

        foreach ($result->events as $event) {
            Event::dispatch($event);
        }

        return $result->response;
    }
}
