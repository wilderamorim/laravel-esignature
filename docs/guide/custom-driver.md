---
description: Write a driver for another signature provider in Laravel and check it with the contract test suite.
---

# Custom drivers

A driver connects the package to one provider. Implement `ElePHPant\ESignature\Contracts\Driver`, register it and run the contract suite on it.

::: warning In development
Nothing is released yet. The interface and the suite may still change before version 0.1.
:::

## Register it

`ESignature::extend()` takes the name that the `driver` setting of a connection uses and a function that makes the driver. Call it in the `boot()` method of a service provider. The example on this page is a driver for an imaginary provider, Acme.

<!-- php
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeApi;
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeDriver;
-->

```php
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Contracts\Foundation\Application;

// Usually in config/esignature.php, under "connections".
config()->set('esignature.connections.acme', ['driver' => 'acme']);

ESignature::extend('acme', function (Application $app, array $config, string $name) {
    return new AcmeDriver($name, new AcmeApi); // your driver and your client
});

echo ESignature::connection('acme')->connection();
```

```text
acme
```

## What a driver has to do

| Method | Rule |
|---|---|
| `connection()` | Returns the name it was made with |
| `validate()` | No HTTP call. Raises `InvalidRequest` or `UnsupportedFeature` |
| `submit()` | Validates, dispatches the events and returns the `Submission`. It is not idempotent |
| `resume()` | Confirms a submission. It never creates a document and never adopts one by guess |
| `find()` | Returns a `RemoteRequest`, or raises `RequestNotFound` |
| `download()` | Returns the file contents, or raises `ArtifactNotAvailable` |

The driver dispatches the events, so that they also run when your application calls `ESignature::connection('acme')`:

1. `SubmissionStarted`, before the first call. The application stores the submission in a listener, and if the listener fails nothing is sent.
2. `SubmissionStepCompleted`, after each step that succeeds. The last one carries the submission with `completed` set to `true`.
3. `SubmissionRejected`, when the provider refused and nothing was created, a rate limit included.

When the driver cannot tell whether the document was created, it raises `UnknownOutcome` with the submission. In doubt, this is the answer: a wrong guess the other way makes a second document.

No exception of the HTTP client leaves the driver, not even as `previous`, and no message carries a URL, a token or a body.

## The example driver

<<< ../../tests/Fixtures/Acme/AcmeDriver.php

## The contract suite

`DriverContractTestCase` is a test case that checks a driver against these rules. It needs [Orchestra Testbench](https://github.com/orchestral/testbench):

```sh
composer require --dev orchestra/testbench
```

Extend it and write three methods:

- `driver()` returns the driver under test;
- `request()` returns a request that the driver accepts, with a document and a signer;
- `arrange()` receives a `Scenario` and fakes the provider to match.

| Scenario | The fake provider has to |
|---|---|
| `SubmitSucceeds` | Accept the submission |
| `SubmitRejected` | Refuse it, so that `submit()` raises `ProviderRejected`, and answer the reads of `resume()` with nothing found |
| `SubmitOutcomeUnknown` | Give no answer, and answer the reads of `resume()` |
| `SubmitRateLimited` | Limit the rate, so that `submit()` raises `RateLimited` |
| `RequestPending` | Accept it and report it as pending, with the title of `request()` |
| `RequestMissing` | Know no id |
| `SignedNotAvailable` | Accept it and have no signed file |

This is the test of the example driver. It runs with the tests of the package:

<<< ../../tests/Contract/AcmeDriverContractTest.php

The suite checks that:

1. `validate()` makes no HTTP call;
2. an invalid request is refused before any HTTP call and without events;
3. the events come in order on success, on refusal and on an unknown outcome. Nothing is sent when a listener of `SubmissionStarted` fails, and no submission with an unknown outcome is announced as completed;
4. a `Submission` survives `toArray()` and `fromArray()` and carries no signer;
5. `resume()` never creates nor adopts a document, and refuses a request with another title or other contents;
6. the exceptions are the ones of the package, with no `previous` and no token in the message.

Two things are beyond the suite, so check them in tests of your own:

- For `resume()`, it looks at the events, at the submission in the exception and at the candidates. A write that changes none of these goes unnoticed.
- For `validate()`, it only tries a request with nothing in it. Test each rule of your driver.

The token checked is the one in `esignature.connections.{name}.token`. If your driver takes it from somewhere else, override `token()`.

::: warning What the suite cannot see
It counts the requests made with [Saloon](https://docs.saloon.dev) and refuses the ones without a mock. It does not see other HTTP clients, `Http` of Laravel included. With one of those, override `providerCalls()` so that it returns how many calls reached the provider, as the test above does. Without it, the checks about calls to the provider prove nothing.
:::

The suite turns on `Saloon\Config::preventStrayRequests()`, which stays on for the rest of the test process, so a later test that sends a Saloon request without a mock fails. The suite turns it on only once: if your tests call `Saloon\Config::allowStrayRequests()`, it does not turn it on again.

To test an application that uses your driver, `ESignature::fake()` builds the driver with your factory and calls only its `validate()`. Neither the factory nor the constructor may make an HTTP call. See [Testing](./testing).
