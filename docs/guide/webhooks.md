---
description: Receive the webhooks of Autentique with Laravel eSignature, verified and turned into events your listeners handle.
---

# Webhooks

The package verifies each webhook of the provider and dispatches Laravel events. It keeps no database: your listeners decide what to store.

## Turn the route on

The route is off by default. In `config/esignature.php`:

```php
// config/esignature.php
return [
    // ... the other keys stay as published
    'webhooks' => [
        'enabled' => true,
        'path' => 'esignature/webhooks',
        'middleware' => [],
    ],
];
```

That registers `POST /esignature/webhooks/{connection}/{secret?}`, named `esignature.webhook`, outside the `web` group, so no session and no CSRF token are involved. Add what you want in `middleware`, such as a rate limit.

The last segment is optional and is there for a driver that authenticates a webhook by a secret in the address. The Autentique driver does not read it: use `/esignature/webhooks/autentique`.

| Answer | When |
|---|---|
| 200, empty | The webhook was verified and every listener finished |
| 401 | The signature is missing or wrong, or no secret is configured |
| 404 | The connection is not configured, or its driver receives no webhooks |
| 500 | A listener threw |

A connection whose settings are broken, such as one without a `driver`, answers 500 with `InvalidConfiguration` in your log.

## Register the endpoints

In the Autentique panel, create two endpoints with the same address, `https://your-app.example.com/esignature/webhooks/autentique`: one for documents and one for signatures. Choose the **JSON** format for both. A form body is not read.

Each endpoint has its own secret. Set both:

```ini
AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT=
AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE=
```

The driver compares `x-autentique-signature` with the HMAC-SHA256 of the raw body for each nonempty secret. With no secret configured, it rejects every webhook.

**Either secret authenticates the entire connection.** The driver accepts any event type with either valid signature. If one secret leaks, rotate it and check events of both types against the provider.

## Events

| Event | `providerType` | What it carries besides the common properties |
|---|---|---|
| `RequestUpdated` | `document.created`, `.updated`, `.deleted`, `signature.created`, `.updated`, `.deleted` | `request`, a `RemoteRequest`, only for a `document.*` type |
| `RequestCompleted` | `document.finished` | `request` |
| `RequestCanceled` | none from Autentique, which does not produce it | `request`, which can be null |
| `SignerViewed` | `signature.viewed` | `signer`, a `SignerState` |
| `SignerSigned` | `signature.accepted` | `signer` |
| `SignerDeclined` | `signature.rejected` | `signer`, with `declineReason` |
| `SignerDeliveryFailed` | `signature.delivery_failed` | `signer` |
| `UnknownWebhookReceived` | any other, or a body without the expected structure | |

Every one has `connection`, `dedupKey`, `providerType`, `reference`, `occurredAt`, `trust` and `raw`, and implements `ProviderEvent`. Listen to that interface to receive them all.

`trust` says how far the content can be believed. Every webhook of Autentique is `Trust::Payload`: the whole body is covered by the signature.

The signature of the owner of the account, which has no role, is answered with 200 and dispatches nothing. A signer event never has `signingUrl`, and a signer by link, WhatsApp or SMS may come without name and email: match it by `signer->id`. The name and the email come only from the user account of the signer, so they may differ from what you sent. A webhook of a signer by phone has not been observed.

## Read a webhook

The route does this for you. `handleWebhook()` verifies the request and returns the events without dispatching them:

<!-- php
use ElePHPant\ESignature\Events\SignerSigned;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
config()->set('esignature.connections.autentique.webhook.secrets', ['document-secret', 'signature-secret']);

$body = json_encode(['url' => 'https://example.test/esignature/webhooks/autentique', 'event' => [
    'id' => 'event-1',
    'type' => 'signature.accepted',
    'data' => [
        'public_id' => 'signer-1',
        'document' => 'document-1',
        'action' => 'Sign',
        'user' => ['name' => 'Ann Doe', 'email' => 'ann@example.com'],
        'signed' => '2030-01-02T03:04:05.000000Z',
    ],
    'created_at' => '2030-01-02T03:04:05.000000Z',
]]);
$request = Illuminate\Http\Request::create('/hooks/acme', 'POST', server: [
    'HTTP_X_AUTENTIQUE_SIGNATURE' => hash_hmac('sha256', $body, 'signature-secret'),
], content: $body);
-->

```php
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Facades\ESignature;

$driver = ESignature::connection('autentique');

if ($driver instanceof ReceivesWebhooks) {
    $result = $driver->handleWebhook($request); // throws InvalidWebhook

    foreach ($result->events as $event) {
        if ($event instanceof SignerSigned) {
            echo json_encode([
                'dedupKey' => $event->dedupKey,
                'type' => $event->providerType,
                'document' => $event->reference?->id,
                'signer' => $event->signer->id,
                'status' => $event->signer->status,
                'trust' => $event->trust,
            ]);
        }
    }
}
```

```json
{
    "dedupKey": "autentique:event-1",
    "type": "signature.accepted",
    "document": "document-1",
    "signer": "signer-1",
    "status": "signed",
    "trust": "payload"
}
```

## Write the listener

The package leaves three things to your application.

1. **Deduplicate.** The same event can arrive again: the provider repeats it when the answer is not a success. Store `dedupKey` permanently, under a unique index. The webhook has no signed timestamp, so a captured body stays valid for ever, and the key is also what stops a replay.
2. **Do not trust the order.** An older event can arrive after a newer one, and `request` can be out of date when you read it. Never move a state backwards: call `find()` before you act.
3. **Make failure retry.** A listener that throws makes the route answer 500, and the provider sends the webhook again. Record `dedupKey` in the same transaction as the work, or a failed attempt is taken for a repeated one and lost.

<!-- php
config()->set('database.default', 'memory');
config()->set('database.connections.memory', ['driver' => 'sqlite', 'database' => ':memory:']);
Illuminate\Support\Facades\Schema::create('webhook_events', function ($table): void {
    $table->string('dedup_key')->primary();
});
MockClient::global([MockResponse::make(['data' => ['document' => [
    'id' => 'document-1',
    'name' => 'Service agreement 2030-017',
    'signatures_count' => 2,
    'signed_count' => 1,
    'rejected_count' => 0,
    'signatures' => [],
]]])]);
-->

```php
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

Event::listen(SignerSigned::class, function (SignerSigned $event) {
    DB::transaction(function () use ($event) {
        // "dedup_key" is unique: a repeated webhook inserts nothing and stops here.
        if (DB::table('webhook_events')->insertOrIgnore(['dedup_key' => $event->dedupKey]) === 0) {
            return;
        }

        // The event is a notice. Ask the provider what is true now.
        $status = ESignature::find($event->reference)->status;

        echo $status->value, PHP_EOL;
    });
});

foreach ([1, 2] as $delivery) {
    Event::dispatch($result->events[0]);
}
```

```text
pending
```

The second delivery printed nothing. A real application registers the listener in a service provider.

The events are dispatched one after the other, inside the request of the provider. Put slow work on a queue. A queued listener receives the event without `raw`, but with the names, emails and decline reason of the signers, so treat the queue as sensitive. Once the job is queued the provider has its 200, and retrying is up to your queue.

## The raw body

`raw` is the decoded body, without the `url` key, which repeats the address of your endpoint. It still holds personal data, such as the CPF, birth date, IP address and location of signers, and file addresses that work without authentication.

The package masks `raw` in dumps and leaves it out of `serialize()`. It does not mask `json_encode()`, so do not log an event as it is. A tool that records request bodies, and the error page of `APP_DEBUG=true`, see the webhook before the package does.

## One connection per tenant

The route serves the connections of `config/esignature.php` only. For connections made with `build()`, write your own route outside the `web` group and hand the request to the driver:

```php
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

// In your application the settings of a tenant come from your database.
$tenants = ['acme' => ['driver' => 'autentique', 'webhook' => ['secrets' => ['signature-secret']]]];

Route::post('hooks/{tenant}', function (Request $request, string $tenant) use ($tenants) {
    $driver = ESignature::build($tenants[$tenant] ?? abort(404), "tenant-{$tenant}");

    abort_unless($driver instanceof ReceivesWebhooks, 404);

    try {
        $result = $driver->handleWebhook($request);
    } catch (InvalidWebhook) {
        abort(401);
    }

    foreach ($result->events as $event) {
        Event::dispatch($event);
    }

    return $result->response;
});

echo app()->handle($request)->getStatusCode(); // the request above, posted to /hooks/acme
```

```text
200
```

The settings need `webhook.secrets` of that account. `reference->connection` is then `tenant-{id}`, which the facade does not know: call `find()` on the driver you build for that tenant.

## Seen in the sandbox

Checked on 2026-12-29 and 2026-12-30:

- each endpoint signs with its own secret;
- `document.finished` arrived before `signature.accepted` for a document with one signer;
- a refusal sent `signature.rejected` and `document.updated`, and no `document.finished`;
- events arrived out of the order they were created in, including `document.created` after `signature.created`;
- after an answer of 500, the same event came back about two minutes later with the same id, body and signature. Only one retry of each was observed.

To test a listener, dispatch the event yourself: every event has a public constructor. [The fake](./testing) sends no webhook.
