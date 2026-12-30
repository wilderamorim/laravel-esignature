<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\WebhookResult;
use ElePHPant\ESignature\Drivers\Autentique\WebhookHandler;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Enums\Trust;
use ElePHPant\ESignature\Events\BaseProviderEvent;
use ElePHPant\ESignature\Events\ProviderEvent;
use ElePHPant\ESignature\Events\RequestCompleted;
use ElePHPant\ESignature\Events\RequestUpdated;
use ElePHPant\ESignature\Events\SignerDeclined;
use ElePHPant\ESignature\Events\SignerDeliveryFailed;
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Events\SignerViewed;
use ElePHPant\ESignature\Events\UnknownWebhookReceived;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Webhooks;
use Illuminate\Http\Request;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

function handleWebhookRequest(Request $request, mixed $secrets = [Webhooks::DOCUMENT_SECRET, Webhooks::SIGNATURE_SECRET]): WebhookResult
{
    return (new WebhookHandler('autentique', $secrets))->handle($request);
}

/** The only event of a webhook. */
function webhookEvent(Request $request): BaseProviderEvent
{
    $events = handleWebhookRequest($request)->events;

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(BaseProviderEvent::class);

    /** @var BaseProviderEvent */
    return $events[0];
}

test('a webhook signed with either secret of the connection is accepted with an empty 200', function (string $secret): void {
    $result = handleWebhookRequest(Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()), $secret));

    expect($result->events)->toHaveCount(1)
        ->and($result->response->getStatusCode())->toBe(200)
        ->and($result->response->getContent())->toBe('');
})->with([Webhooks::DOCUMENT_SECRET, Webhooks::SIGNATURE_SECRET]);

test('a webhook that is not signed with a secret of the connection is refused', function (?string $secret): void {
    $request = Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()), $secret);

    expect(fn () => handleWebhookRequest($request))
        ->toThrow(InvalidWebhook::class, 'The signature of the webhook is missing or wrong.');
})->with(['wrong' => 'another-secret', 'missing' => null, 'empty key' => '']);

test('the secret of another endpoint type does not verify when only one is configured', function (): void {
    $request = Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()));

    expect(fn () => handleWebhookRequest($request, [Webhooks::DOCUMENT_SECRET]))->toThrow(InvalidWebhook::class);
});

test('the signature is of the raw body, byte by byte', function (): void {
    $signed = Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()));
    $changed = Request::create('/', 'POST', server: [
        'HTTP_X_AUTENTIQUE_SIGNATURE' => (string) $signed->headers->get('x-autentique-signature'),
    ], content: $signed->getContent().' ');

    expect(fn () => handleWebhookRequest($changed))->toThrow(InvalidWebhook::class);
});

test('without a secret every webhook is refused, even one signed with an empty key', function (mixed $secrets): void {
    $request = Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()), '');

    expect(fn () => handleWebhookRequest($request, $secrets))->toThrow(InvalidWebhook::class, 'No webhook secret is configured.');
})->with([
    'no key' => [null],
    'unset variables' => [[null, null]],
    'empty and blank' => [['', '   ']],
    'a text where the list goes' => ['a-secret'],
    'not texts' => [[123, true]],
]);

test('an empty secret does not hide the one after it', function (): void {
    $request = Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()));

    expect(handleWebhookRequest($request, [null, Webhooks::SIGNATURE_SECRET])->events)->toHaveCount(1);
});

test('the exception of a refused webhook carries nothing of the request', function (): void {
    $request = Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature()), 'another-secret');

    $exception = rescue(fn () => handleWebhookRequest($request), fn (Throwable $thrown): Throwable => $thrown, false);

    expect($exception)->toBeInstanceOf(InvalidWebhook::class)
        ->and($exception instanceof InvalidWebhook ? $exception->connection : null)->toBe('autentique')
        ->and($exception instanceof InvalidWebhook ? $exception->getPrevious() : false)->toBeNull();

    assertHidden(
        $exception instanceof Throwable ? $exception->getMessage() : '',
        ['private-path', 'ann@example.com', Webhooks::SIGNATURE_SECRET],
    );
});

test('each type dispatches its event', function (string $type, array $data, string $class, string $documentId): void {
    /** @var class-string $class */
    $event = webhookEvent(Webhooks::request(Webhooks::payload($type, $data)));

    expect($event)->toBeInstanceOf($class)->toBeInstanceOf(ProviderEvent::class)
        ->and($event->connection)->toBe('autentique')
        ->and($event->dedupKey)->toBe('autentique:event-1')
        ->and($event->providerType)->toBe($type)
        ->and($event->trust)->toBe(Trust::Payload)
        ->and($event->reference)->toEqual(new RequestReference('autentique', $documentId))
        ->and($event->occurredAt?->format('c'))->toBe('2030-01-02T03:04:05+00:00');
})->with([
    ['document.created', Webhooks::document(), RequestUpdated::class, 'document-1'],
    ['document.updated', Webhooks::document(), RequestUpdated::class, 'document-1'],
    ['document.deleted', Webhooks::document(), RequestUpdated::class, 'document-1'],
    ['document.finished', Webhooks::document(), RequestCompleted::class, 'document-1'],
    ['signature.created', Webhooks::signature(), RequestUpdated::class, 'document-1'],
    ['signature.updated', Webhooks::signature(), RequestUpdated::class, 'document-1'],
    ['signature.deleted', Webhooks::signature(), RequestUpdated::class, 'document-1'],
    ['signature.viewed', Webhooks::signature(), SignerViewed::class, 'document-1'],
    ['signature.accepted', Webhooks::signature(), SignerSigned::class, 'document-1'],
    ['signature.rejected', Webhooks::signature(), SignerDeclined::class, 'document-1'],
    ['signature.delivery_failed', Webhooks::signature(), SignerDeliveryFailed::class, 'document-1'],
]);

test('only an event about a document has the request', function (): void {
    $document = webhookEvent(Webhooks::request(Webhooks::payload('document.finished', Webhooks::document(['signed_count' => 1]))));
    $signature = webhookEvent(Webhooks::request(Webhooks::payload('signature.updated', Webhooks::signature())));

    assert($document instanceof RequestCompleted && $signature instanceof RequestUpdated);

    expect($signature->request)->toBeNull()
        ->and($document->request?->status)->toBe(Status::Completed)
        ->and($document->request?->title)->toBe('Service agreement 2030-017')
        ->and($document->request?->signerCount)->toBe(1)
        // The owner of the account is left out.
        ->and($document->request?->signers)->toHaveCount(1)
        ->and($document->request?->signers[0]->id)->toBe('signer-1');
});

test('a document event maps the signatures in the format of the webhook', function (): void {
    $event = webhookEvent(Webhooks::request(Webhooks::payload('document.updated', Webhooks::document([
        'rejected_count' => 1,
        'signatures' => [Webhooks::signature([
            'action' => 'SignAsAWitness',
            'viewed' => '2030-01-02T04:00:00.000000Z',
            'rejected' => '2030-01-02T05:00:00.000000Z',
            'reason' => 'Wrong amount',
        ])],
    ]))));

    assert($event instanceof RequestUpdated && $event->request !== null);
    $signer = $event->request->signers[0];

    expect($event->request->status)->toBe(Status::Declined)
        ->and($signer->name)->toBe('Ann Doe')
        ->and($signer->email)->toBe('ann@example.com')
        ->and($signer->role)->toBe(Role::Witness)
        ->and($signer->status)->toBe(SignerStatus::Declined)
        ->and($signer->viewedAt?->format('H:i'))->toBe('04:00')
        ->and($signer->declinedAt?->format('H:i'))->toBe('05:00')
        ->and($signer->signedAt)->toBeNull()
        ->and($signer->declineReason)->toBe('Wrong amount')
        ->and($signer->signingUrl)->toBeNull();
});

test('a deleted document has an unknown status', function (): void {
    $event = webhookEvent(Webhooks::request(Webhooks::payload('document.deleted', Webhooks::document([
        'deleted_at' => '2030-01-03T00:00:00.000000Z',
    ]))));

    assert($event instanceof RequestUpdated);

    expect($event->request?->status)->toBe(Status::Unknown);
});

test('a signer event carries the state of the signer', function (array $overrides, SignerStatus $status): void {
    /** @var array<string, mixed> $overrides */
    $event = webhookEvent(Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature($overrides))));

    assert($event instanceof SignerSigned);

    expect($event->signer->id)->toBe('signer-1')
        ->and($event->signer->role)->toBe(Role::Sign)
        ->and($event->signer->status)->toBe($status);
})->with([
    'pending' => [[], SignerStatus::Pending],
    'viewed' => [['viewed' => '2030-01-02T04:00:00.000000Z'], SignerStatus::Viewed],
    'signed' => [['viewed' => '2030-01-02T04:00:00.000000Z', 'signed' => '2030-01-02T05:00:00.000000Z'], SignerStatus::Signed],
]);

test('a signer by link may come without a user', function (): void {
    $event = webhookEvent(Webhooks::request(Webhooks::payload('signature.viewed', Webhooks::signature(['user' => null]))));

    assert($event instanceof SignerViewed);

    expect($event->signer->id)->toBe('signer-1')
        ->and($event->signer->name)->toBeNull()
        ->and($event->signer->email)->toBeNull();
});

// Synthetic, in the inferred shape: a webhook of a signer by phone was not observed.
test('a signer by phone without a user is known by its id', function (): void {
    $signature = Webhooks::signature(['public_id' => 'signer-by-phone', 'user' => null]);
    $event = webhookEvent(Webhooks::request(Webhooks::payload('signature.viewed', $signature)));

    assert($event instanceof SignerViewed);

    expect($event->signer->id)->toBe('signer-by-phone')
        ->and($event->signer->name)->toBeNull()
        ->and($event->signer->email)->toBeNull();
});

test('a signature of the owner of the account is confirmed and dispatches nothing', function (string $type): void {
    $result = handleWebhookRequest(Webhooks::request(Webhooks::payload($type, Webhooks::signature(['action' => null]))));

    expect($result->events)->toBe([])
        ->and($result->response->getStatusCode())->toBe(200);
})->with(['signature.created', 'signature.updated', 'signature.viewed', 'signature.accepted', 'signature.delivery_failed']);

test('a verified body of an unknown type or without the structure is an unknown webhook', function (
    array|string $payload,
    string $type,
): void {
    $request = Webhooks::request($payload);
    $event = webhookEvent($request);

    expect($event)->toBeInstanceOf(UnknownWebhookReceived::class)
        ->and($event->providerType)->toBe($type)
        ->and($event->reference)->toBeNull()
        ->and($event->trust)->toBe(Trust::Payload);

    expect(handleWebhookRequest($request)->response->getStatusCode())->toBe(200);
})->with([
    'a member event' => [Webhooks::payload('member.created', ['id' => 'member-1']), 'member.created'],
    'a new signature type' => [Webhooks::payload('signature.biometric_approved', Webhooks::signature()), 'signature.biometric_approved'],
    'no type' => [['event' => ['id' => 'event-1', 'data' => []]], ''],
    'a type that is not a text' => [['event' => ['id' => 'event-1', 'type' => ['document.created']]], ''],
    'a document without id' => [Webhooks::payload('document.updated', ['name' => 'x']), 'document.updated'],
    'a document with an empty id' => [Webhooks::payload('document.finished', ['id' => '']), 'document.finished'],
    'a signature without action' => [Webhooks::payload('signature.accepted', ['public_id' => 'signer-1', 'document' => 'document-1']), 'signature.accepted'],
    'a signature without document' => [Webhooks::payload('signature.accepted', Webhooks::signature(['document' => null])), 'signature.accepted'],
    'a signature without id' => [Webhooks::payload('signature.viewed', Webhooks::signature(['public_id' => 7])), 'signature.viewed'],
    'data that is not an object' => [['event' => ['id' => 'event-1', 'type' => 'document.created', 'data' => 'document']], 'document.created'],
    'no event' => [['id' => 'webhook-1'], ''],
    'a form body' => ['type=document.created&id=event-1', ''],
    'a JSON text' => ['"document"', ''],
    'an empty body' => ['', ''],
]);

test('an unknown webhook keeps the id of the event, and without one its body is the key', function (): void {
    $withId = webhookEvent(Webhooks::request(Webhooks::payload('member.created', [])));
    $known = webhookEvent(Webhooks::request(['event' => ['type' => 'document.created', 'data' => ['id' => 'document-1']]]));
    $body = 'not json';
    $without = webhookEvent(Webhooks::request($body));

    expect($withId->dedupKey)->toBe('autentique:event-1')
        ->and($known)->toBeInstanceOf(UnknownWebhookReceived::class)
        ->and($known->providerType)->toBe('document.created')
        ->and($without->dedupKey)->toBe('autentique:sha256:'.hash('sha256', $body));
});

test('an unreadable date leaves the moment unknown', function (mixed $date): void {
    $event = webhookEvent(Webhooks::request(Webhooks::payload('document.created', Webhooks::document(), ['created_at' => $date])));

    expect($event->occurredAt)->toBeNull();
})->with(['a word' => 'tomorrow', 'a word before the date' => 'noon 2030-01-02', 'no such day' => '2030-13-45', 'a number' => 1893553445]);

test('a repeated webhook has the same key, and the order of arrival is kept as it is', function (): void {
    $newer = Webhooks::payload('document.updated', Webhooks::document(), [
        'id' => 'event-2', 'created_at' => '2030-01-02T03:04:06.000000Z',
    ]);
    $older = Webhooks::payload('document.created', Webhooks::document());

    $keys = array_map(
        static fn (array $payload): string => webhookEvent(Webhooks::request($payload))->dedupKey,
        [$newer, $older, $older],
    );

    expect($keys)->toBe(['autentique:event-2', 'autentique:event-1', 'autentique:event-1']);
});

test('the raw body is the webhook without the address of the endpoint', function (): void {
    $payload = Webhooks::payload('signature.accepted', Webhooks::signature());
    $event = webhookEvent(Webhooks::request($payload));
    unset($payload['url']);

    expect($event->raw)->toBe($payload);

    assertHidden((string) json_encode($event->raw), ['private-path']);
});

test('a serialized event carries no raw body', function (string $type, array $data): void {
    $event = webhookEvent(Webhooks::request(Webhooks::payload($type, $data + ['extra' => 'only-in-the-raw-body'])));
    $serialized = serialize($event);
    $restored = unserialize($serialized);

    assertHidden($serialized, ['only-in-the-raw-body', '203.0.113.7', 'private-path', '1990-01-01']);

    expect($restored)->toBeInstanceOf($event::class);

    /** @var BaseProviderEvent $restored */
    expect($restored->raw)->toBe([])
        ->and($restored->dedupKey)->toBe($event->dedupKey)
        ->and($restored->connection)->toBe($event->connection)
        ->and($restored->providerType)->toBe($event->providerType)
        ->and($restored->trust)->toBe($event->trust)
        ->and($restored->reference)->toEqual($event->reference)
        ->and($restored->occurredAt)->toEqual($event->occurredAt)
        ->and(serialize($restored))->toBe($serialized);
})->with([
    ['document.updated', Webhooks::document()],
    ['document.finished', Webhooks::document()],
    ['signature.updated', Webhooks::signature()],
    ['signature.viewed', Webhooks::signature()],
    ['signature.accepted', Webhooks::signature()],
    ['signature.rejected', Webhooks::signature()],
    ['signature.delivery_failed', Webhooks::signature()],
    ['member.created', ['id' => 'member-1']],
]);

test('a dump of an event shows nothing of the raw body or of the signer', function (string $type, array $data): void {
    $event = webhookEvent(Webhooks::request(Webhooks::payload($type, $data + ['extra' => 'only-in-the-raw-body'])));
    $shown = dumped($event).(new CliDumper)->dump((new VarCloner)->cloneVar($event), true);

    assertHidden($shown, ['only-in-the-raw-body', '203.0.113.7', 'ann@example.com', 'Ann Doe', '1990-01-01']);
    expect($shown)->toContain('********', 'autentique:event-1');
})->with([
    ['document.updated', Webhooks::document()],
    ['signature.accepted', Webhooks::signature()],
    ['member.created', ['id' => 'member-1']],
]);

test('an event with no raw body dumps it as empty', function (): void {
    $event = webhookEvent(Webhooks::request('"x"'));

    expect($event->raw)->toBe([])
        ->and($event->__debugInfo()['raw'])->toBe([]);
});

test('the driver reads the secrets of its connection, without a token or the sandbox', function (): void {
    config()->set('esignature.connections.autentique.webhook.secrets', [Webhooks::SIGNATURE_SECRET]);

    $driver = ESignature::connection('autentique');

    assert($driver instanceof ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks);

    $result = $driver->handleWebhook(Webhooks::request(Webhooks::payload('signature.accepted', Webhooks::signature())));

    expect($result->events[0])->toBeInstanceOf(SignerSigned::class);
});

test('a driver built without webhook settings refuses the webhook', function (mixed $webhook): void {
    $driver = ESignature::build(['driver' => 'autentique', 'webhook' => $webhook], 'tenant-1');

    assert($driver instanceof ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks);

    expect(fn () => $driver->handleWebhook(Webhooks::request([])))->toThrow(InvalidWebhook::class);
})->with([[null], ['secrets'], [[]]]);
