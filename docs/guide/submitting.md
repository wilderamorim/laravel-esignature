---
description: Send a PDF for signature with Laravel eSignature, store the submission, handle the events and an unknown outcome.
---

# Submitting

`submit()` sends the request to the provider. There are three ways it can end: the document was created, it was certainly not created, or nobody knows.

::: warning In development
Nothing is released yet. Autentique sends documents. `resume()` and `find()` are not available for it yet.
:::

## The submission

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

Illuminate\Support\Facades\Storage::fake('local')->put('contracts/2030-017.pdf', '%PDF-1.7 contract');
config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
MockClient::global([MockResponse::make(['data' => ['createDocument' => [
    'id' => 'document-1', 'name' => 'Service agreement 2030-017',
    'signatures_count' => 1, 'signed_count' => 0, 'rejected_count' => 0,
    'signatures' => [['public_id' => 'signer-1', 'email' => 'ann@example.com', 'action' => ['name' => 'SIGN']]],
]]])]);
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromDisk('local', 'contracts/2030-017.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));

use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use Illuminate\Support\Facades\Event;

// Usually in a service provider. Keep these listeners synchronous.
Event::listen(SubmissionStarted::class, function (SubmissionStarted $event) {
    echo 'store ', json_encode($event->submission->completed), PHP_EOL;
    // Contract::find($id)->update(['submission' => $event->submission->toArray()]);
});
Event::listen(SubmissionStepCompleted::class, fn () => print 'sent'.PHP_EOL);
Event::listen(SubmissionRejected::class, fn () => print 'refused'.PHP_EOL);

$submission = ESignature::submit($request);

echo implode(', ', array_keys($submission->toArray()));
```

```text
store false
sent
id, connection, title, document_hashes, started_at, remote_id, last_step, completed
```

A `Submission` is what your application stores. `id` is made by the package before anything is sent, and `remote_id` is the id the provider gave. `toArray()` and `Submission::fromArray()` move it to and from your database. It holds no signer, link or personal data besides the title. `$submission->remote`, what the provider answered, is not serialized.

`document_hashes` is the SHA-256 of the bytes you handed to the package. It does not prove what the provider stored.

## Events

| Event | When | Use it to |
|---|---|---|
| `SubmissionStarted` | Before anything is sent | Store the submission. If the listener fails, nothing is sent |
| `SubmissionStepCompleted` | The provider created the document | Store the remote id |
| `SubmissionRejected` | The provider certainly created nothing | Mark the attempt as refused |

If a listener of `SubmissionStepCompleted` fails, `submit()` throws the exception of that listener, but the document has already been created and sent. **Do not send again without checking**: look for it as described [below](#when-the-outcome-is-unknown). Keeping what `SubmissionStarted` gave you, and not letting a job retry by itself, protects you from a second, billed document.

An unknown outcome dispatches only `SubmissionStarted`. A request that fails the validation or the settings of the connection dispatches nothing.

## When the outcome is unknown

A timeout, a server error, an HTTP 408 or 499, or an unreadable answer raise `UnknownOutcome`. In the sandbox, a request that timed out had still created the document.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make('', 500)]);
-->

```php
use ElePHPant\ESignature\Exceptions\UnknownOutcome;

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    // The document may exist. Store this and check before doing anything else.
    echo json_encode([
        'completed' => $exception->submission->completed,
        'remoteId' => $exception->submission->remoteId,
    ]);
}
```

```text
store false
{"completed":false,"remoteId":null}
```

**Never call `submit()` again because of this exception.** You would create, and pay for, a second document. The package does not retry, and it cannot recognize the document by its file, because Autentique rewrites the PDF.

For now, look for the document in the Autentique panel by its title. In the sandbox, first enable the display of test documents on the API keys page of the panel, which hides them otherwise. Autentique deletes them after a few days. A title with an identifier of yours, such as a contract number, makes that easy. `resume()` will help with this check once the Autentique driver has it.

## Sending once

Two clicks on a button, or a job that runs twice, send two documents. Take a lock on a key of your own and check what you stored before sending.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make(['data' => ['createDocument' => ['id' => 'document-2']]])]);
-->

```php
use Illuminate\Support\Facades\Cache;

$contractId = 17;

Cache::lock("send-contract:{$contractId}", 120)->get(function () use ($request) {
    // Return here if a submission of this contract is already stored.
    ESignature::submit($request);
});

echo 'done';
```

```text
store false
sent
done
```

If you send from a queue, do not let the job retry by itself after `UnknownOutcome`.

## Errors

A certain refusal raises its own exception. See [Errors](./errors).
