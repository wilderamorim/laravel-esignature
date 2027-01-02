<?php

declare(strict_types=1);

use ElePHPant\ESignature\ESignatureServiceProvider;
use ElePHPant\ESignature\Events\ProviderEvent;
use ElePHPant\ESignature\Events\RequestUpdated;
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Tests\Fixtures\Autentique\Webhooks;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\call;

/** Boots the provider again with the route on, as an application with "webhooks.enabled" does. */
function enableWebhooks(mixed $enabled = true): void
{
    config()->set('esignature.webhooks.enabled', $enabled);
    config()->set('esignature.connections.autentique.webhook.secrets', [
        Webhooks::DOCUMENT_SECRET, Webhooks::SIGNATURE_SECRET,
    ]);
    (new ESignatureServiceProvider(app()))->boot();
    Route::getRoutes()->refreshNameLookups();
}

/**
 * The raw body as the provider posts it: no session, no CSRF token.
 *
 * @param  array<mixed>  $payload
 * @return TestResponse<Response>
 */
function postWebhook(
    array $payload,
    ?string $secret = Webhooks::SIGNATURE_SECRET,
    string $connection = 'autentique',
    string $segment = '',
): TestResponse {
    $request = Webhooks::request($payload, $secret);

    return call(
        'POST',
        "/esignature/webhooks/{$connection}{$segment}",
        server: $request->server->all(),
        content: $request->getContent(),
    );
}

test('there is no route unless the configuration turns it on', function (mixed $enabled): void {
    enableWebhooks($enabled);

    expect(Route::has('esignature.webhook'))->toBeFalse();
    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()))->assertNotFound();
})->with([false, 'false', '', null]);

test('the route is outside the web group and takes the middleware of the configuration', function (mixed $enabled): void {
    config()->set('esignature.webhooks.middleware', ['throttle:60,1']);
    enableWebhooks($enabled);

    $route = Route::getRoutes()->getByName('esignature.webhook');

    expect($route?->uri())->toBe('esignature/webhooks/{connection}/{secret?}')
        ->and($route?->methods())->toBe(['POST'])
        ->and($route?->gatherMiddleware())->toBe(['throttle:60,1']);
})->with([true, '1', 'true']);

test('a single middleware may be written as a text', function (): void {
    config()->set('esignature.webhooks.middleware', 'throttle:60,1');
    enableWebhooks();

    expect(Route::getRoutes()->getByName('esignature.webhook')?->gatherMiddleware())->toBe(['throttle:60,1']);
});

test('the path of the configuration is used', function (): void {
    config()->set('esignature.webhooks.path', 'hooks/signatures/');
    enableWebhooks();

    expect(Route::getRoutes()->getByName('esignature.webhook')?->uri())->toBe('hooks/signatures/{connection}/{secret?}');
});

test('a verified webhook answers 200 and dispatches its events', function (): void {
    enableWebhooks();
    Event::fake();

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()))->assertOk()->assertContent('');

    Event::assertDispatched(SignerSigned::class, 1);
});

test('a listener of the common interface receives every event', function (): void {
    enableWebhooks();
    $keys = [];
    Event::listen(ProviderEvent::class, function (RequestUpdated $event) use (&$keys): void {
        $keys[] = $event->dedupKey;
    });

    postWebhook(Webhooks::payload('document.updated', Webhooks::document()), Webhooks::DOCUMENT_SECRET)->assertOk();
    postWebhook(Webhooks::payload('document.updated', Webhooks::document()), Webhooks::DOCUMENT_SECRET)->assertOk();

    // The package does not deduplicate.
    expect($keys)->toBe(['autentique:event-1', 'autentique:event-1']);
});

test('the signature of the owner answers 200 and dispatches nothing', function (): void {
    enableWebhooks();
    Event::fake();

    postWebhook(Webhooks::payload('signature.created', Webhooks::signature(['action' => null])))->assertOk();

    Event::assertNotDispatched(RequestUpdated::class);
});

test('a webhook that cannot be verified answers 401 and dispatches nothing', function (?string $secret): void {
    enableWebhooks();
    Event::fake();

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()), $secret)
        ->assertUnauthorized()
        ->assertContent('');

    Event::assertNotDispatched(SignerSigned::class);
})->with(['wrong' => 'another-secret', 'missing' => null]);

test('a connection that is not configured or takes no webhooks answers 404', function (string $connection): void {
    app(ElePHPant\ESignature\ESignatureManager::class)->extend('fixture', fn ($app, array $config, string $name) => new FixtureDriver($name));
    config()->set('esignature.connections.other', ['driver' => 'fixture']);
    enableWebhooks();

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()), connection: $connection)->assertNotFound();
})->with(['missing', 'other', 'autentique.webhook']);

test('a listener that fails answers 500, so the provider sends it again', function (): void {
    enableWebhooks();
    Event::listen(SignerSigned::class, function (): void {
        throw new RuntimeException('The database is down.');
    });

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()))->assertInternalServerError();
});

test('the address takes an optional secret segment, and the address without it keeps working', function (string $segment): void {
    enableWebhooks();
    Event::fake();

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()), segment: $segment)->assertOk();

    Event::assertDispatched(SignerSigned::class, 1);
})->with(['without' => '', 'trailing slash' => '/', 'with' => '/url-secret']);

test('the secret segment replaces no verification of the driver', function (): void {
    enableWebhooks();

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()), null, segment: '/url-secret')
        ->assertUnauthorized()
        ->assertContent('');
});

test('a driver reads the secret segment from the request', function (): void {
    enableWebhooks();

    $route = Route::getRoutes()->match(Illuminate\Http\Request::create('/esignature/webhooks/autentique/url-secret', 'POST'));

    expect($route->parameter('secret'))->toBe('url-secret');
});

test('a connection that is not configured answers 404 with a secret segment too', function (): void {
    enableWebhooks();

    postWebhook(Webhooks::payload('signature.accepted', Webhooks::signature()), connection: 'missing', segment: '/url-secret')
        ->assertNotFound();
});

test('the named route is built with and without the secret', function (): void {
    enableWebhooks();

    expect(route('esignature.webhook', ['connection' => 'autentique'], false))->toBe('/esignature/webhooks/autentique')
        ->and(route('esignature.webhook', ['connection' => 'autentique', 'secret' => 'url-secret'], false))
        ->toBe('/esignature/webhooks/autentique/url-secret');
});
