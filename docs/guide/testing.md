---
description: Test a Laravel application that sends documents for signature with ESignature::fake(), with no request to a provider.
---

# Testing

`ESignature::fake()` lets you test the code that sends and follows documents without calling a provider.

::: danger Http::fake() does not reach this package
The HTTP client of the package is [Saloon](https://docs.saloon.dev). `Http::fake()` and `Http::preventStrayRequests()` of Laravel have no effect on it, so a test without `ESignature::fake()` calls the real provider. As a safety net, call `Saloon\Config::preventStrayRequests()` once in the setup of your tests: any request without a Saloon mock then fails.
:::

::: warning In development
Nothing is released yet. The examples use the default `autentique` connection with no token: the fake applies the rules of the driver and calls nobody.
:::

## Fake the package

Call `fake()` at the start of the test, before your code takes the manager or a driver. It replaces the manager in the facade and in the container. From then on every connection is a fake driver, including the ones made with `build()`. A manager or driver taken before `fake()` stays real: it calls the provider, and the assertions do not see it.

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Facades\ESignature;

$fake = ESignature::fake();

// The code under test would do this part.
$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'))
    ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link));

$submission = ESignature::submit($request);

echo json_encode([
    'completed' => $submission->completed,
    'connection' => $submission->connection,
]);
```

```json
{
    "completed": true,
    "connection": "autentique"
}
```

`submit()` dispatches `SubmissionStarted` and `SubmissionStepCompleted`, as a driver does, so your listeners run.

## Assertions

```php
use ElePHPant\ESignature\Data\SignatureRequest;

$fake->assertSubmitted();
$fake->assertSubmitted(fn (SignatureRequest $sent, string $connection) => $sent->title === 'Service agreement 2030-017');
$fake->assertSubmittedCount(1);

echo 'passed';
```

```text
passed
```

| Assertion | Passes when |
|---|---|
| `assertSubmitted($callback)` | At least one request was submitted. With a callback, it has to return `true` for one of them. It receives the request and the name of the connection |
| `assertNothingSubmitted()` | No request was submitted |
| `assertSubmittedCount($count)` | Exactly that many requests were submitted |

A request counts as submitted once it is sent, whatever the answer is. A refusal and a submission without answer count, so `assertSubmittedCount(1)` shows that your code did not send again. A request that fails the validation does not count.

The same methods work through the facade, as in `ESignature::assertNothingSubmitted()`.

## Follow a request

`find()` returns what was submitted, as pending, with one state per signer. A signer reached by link gets a made-up address under `https://example.test/`. A signer by WhatsApp or SMS comes without email and without link, and the fake sends no message and simulates no delivery. Use `markSigned()` and `markDeclined()` to move the request on. Without a signer id, `markSigned()` signs for everyone who has not answered.

```php
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Facades\ESignature;

$reference = $submission->reference();
[$ann, $bob] = ESignature::find($reference)->signers;

$fake->markSigned($reference, $ann->id);
$partial = ESignature::find($reference);

$fake->markSigned($reference);
$done = ESignature::find($reference);

echo $partial->status->value, ' ', $partial->signedCount, PHP_EOL;
echo $done->status->value, ' ', $done->signedCount, PHP_EOL;
echo str_starts_with(ESignature::download($reference, Artifact::Signed), '%PDF-') ? 'signed file' : 'other';
```

```text
pending 1
completed 2
signed file
```

`download()` with `Artifact::Original` returns a PDF that differs from the one you sent, because a provider may rewrite the file it receives. `Artifact::Signed` raises `ArtifactNotAvailable` until someone signs. An id that the fake did not create raises `RequestNotFound`.

A declined request:

```php
use ElePHPant\ESignature\Facades\ESignature;

$other = ESignature::submit($request)->reference();
$fake->markDeclined($other, ESignature::find($other)->signers[0]->id, 'Wrong amount.');

$declined = ESignature::find($other);

echo $declined->status->value, ': ', $declined->signers[0]->declineReason;
```

```text
declined: Wrong amount.
```

## Failures

`throwOnNextSubmit()` makes the next submission fail with the exception you give it. `ProviderRejected`, `InvalidRequest`, `PlanOrPermission` and `RateLimited` also dispatch `SubmissionRejected`.

```php
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Facades\ESignature;

$fake->throwOnNextSubmit(new RateLimited('Too many requests.', retryAfter: 30));

try {
    ESignature::submit($request);
} catch (RateLimited $exception) {
    echo $exception->retryAfter;
}
```

```text
30
```

`unknownOutcomeOnNextSubmit()` covers the hardest case: the provider did not answer, and the document may exist. By default the fake creates it, so `resume()` offers it as a candidate. With `unknownOutcomeOnNextSubmit(created: false)` there is no candidate. `resume()` never picks one by itself.

```php
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Facades\ESignature;

$fake = ESignature::fake(); // a new fake starts empty
$fake->unknownOutcomeOnNextSubmit();

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    $unanswered = $exception->submission;
}

try {
    ESignature::resume($unanswered, $request);
} catch (UnknownOutcome $exception) {
    $candidate = $exception->candidates[0];
}

// Your application checked that the candidate is the right one.
$resumed = ESignature::resume($unanswered->withRemoteId($candidate->id), $request);

$fake->assertSubmittedCount(1);
echo $resumed->completed ? 'confirmed' : 'open';
```

```text
confirmed
```

## Validation

The fake uses the validation of the driver configured for the connection, so a request that the driver refuses fails in your test too. A connection that is not configured accepts any request. A configured connection whose driver is not registered raises `InvalidConfiguration` when a request is validated or submitted. Without the fake, `connection()` already raises it.

With the `autentique` connection, the [rules of Autentique](./autentique#rules-of-the-local-validation) apply:

```php
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Facades\ESignature;

try {
    ESignature::submit($request->signer(new Signer(email: 'ann+test@example.com')));
} catch (InvalidRequest $exception) {
    echo implode(', ', array_keys($exception->errors));
}
```

```text
signers.2.email
```

`build()` refuses what the real one refuses, such as the name of a configured connection or a driver that is not registered.

## What the fake does not do

- It does not fail on a connection name that is not configured. After a submission made with `build()`, `ESignature::find()`, `download()` and `resume()` pass in the test, while in your application the real manager raises `InvalidConfiguration`. Call them on the driver: `ESignature::build(...)->find($reference)`.
- It does not apply plan rules, limits or deadlines. An expired request stays pending.
- It sends no webhook. To test your listener, dispatch the event yourself.
- It has no capabilities.
- It tells documents apart by the name of the connection, not by the token. Give each tenant its own name in a test about tenants.
- It does not follow the order of the signers: you can sign in any order.
