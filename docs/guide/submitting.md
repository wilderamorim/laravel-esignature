---
description: Send a PDF for signature with Laravel eSignature, store the submission, handle the events and an unknown outcome.
---

# Submitting

`submit()` sends the request to the provider. The driver can confirm creation, classify the response as a refusal or report an unknown outcome.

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
| `SubmissionStepCompleted` | A step succeeded: the only one of Autentique, or [each one of D4Sign](#sending-in-steps) | Store the remote id and the step |
| `SubmissionRejected` | The provider refused the request | Nothing was created, except that an HTTP 429 is uncertain: reconcile it before sending again |

If a listener of `SubmissionStepCompleted` fails, `submit()` throws the exception of that listener, but the document has already been created: with Autentique it was also sent, with D4Sign the steps after that event did not run. **Do not send again without checking**: look for it as described [below](#when-the-outcome-is-unknown). Keeping what `SubmissionStarted` gave you, and not letting a job retry by itself, protects you from a second, billed document.

An unknown outcome dispatches only `SubmissionStarted`. A request that fails the validation or the settings of the connection dispatches nothing.

## When the outcome is unknown

A timeout, a server error, an HTTP 408 or 499, or an unreadable answer raise `UnknownOutcome`. In the sandbox, a request that timed out had still created the document.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make('', 500)]);
-->

```php
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    // The document may exist. Store this and check before doing anything else.
    $unanswered = $exception->submission;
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

**Never call `submit()` again because of this exception.** You would create, and pay for, a second document. The package does not retry, and it cannot recognize the document by its file: a provider may rewrite the PDF, as Autentique does.

## Resume

`resume()` helps to check an unanswered submission. It never creates a document and never adopts one by guess. Give it the stored submission and the same request again: the title and the bytes of the document have to be the ones sent, or it raises `InvalidRequest`.

<!-- php
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\SearchDocuments;

$found = [
    'id' => 'document-7', 'name' => 'Service agreement 2030-017', 'created_at' => gmdate('Y-m-d\TH:i:s.000000\Z'),
    'signatures_count' => 1, 'signed_count' => 0, 'rejected_count' => 0,
    'signatures' => [['public_id' => 'signer-1', 'email' => 'ann@example.com', 'action' => ['name' => 'SIGN']]],
];
MockClient::destroyGlobal();
MockClient::global([
    SearchDocuments::class => MockResponse::make(['data' => ['documents' => ['data' => [$found]]]]),
    GetDocument::class => MockResponse::make(['data' => ['document' => $found]]),
]);
$stored = $unanswered->toArray();
-->

```php
use ElePHPant\ESignature\Data\Submission;

$submission = Submission::fromArray($stored); // what you saved from the exception

try {
    ESignature::resume($submission, $request);
} catch (UnknownOutcome $exception) {
    foreach ($exception->candidates as $candidate) {
        echo "candidate {$candidate->id}", PHP_EOL;
    }
}

// After you checked that the candidate is yours, in the panel or with find() and download():
$confirmed = ESignature::resume($submission->withRemoteId('document-7'), $request);

echo json_encode(['completed' => $confirmed->completed, 'remoteId' => $confirmed->remoteId]);
```

```text
candidate document-7
sent
{"completed":true,"remoteId":"document-7"}
```

Without a remote id, `resume()` always raises `UnknownOutcome`. The `candidates` are the documents with exactly that title, created no earlier than the submission (with a tolerance of `reconcile_skew` seconds) and with the same signers: the emails, the names of the signers by link and, for [WhatsApp and SMS](./autentique#whatsapp-and-sms), the channel and the name. They may be none, one or several. None of them is proof, because the same title and signers can belong to another file.

With `withRemoteId()`, `resume()` asks the provider for that id, checks that its title is yours and returns the completed submission. It dispatches `SubmissionStepCompleted` if the submission was not completed. An id the provider does not know raises `RequestNotFound`, and one of another title raises `InvalidRequest`.

Know the limits:

- **An empty list does not prove that nothing was created.** Only the first page of 60 documents is read.
- The search looks in the folder of `AutentiqueOptions::$folderId`. Without one, it does not see documents inside folders.
- `resume()` validates the request first, so one with a deadline that has already passed raises `InvalidRequest`. In that case, build the request again without `expiresAt()`, with the same title and documents, and call `resume()`. It never sends the deadline.
- You can also look for it in the Autentique panel by its title. In the sandbox, first enable the display of test documents on the API keys page, which hides them otherwise.

A title with an identifier of yours, such as a contract number, makes this check easy. Calling `submit()` again is your decision, after you looked.

## Sending in steps

[D4Sign](./d4sign) creates and sends a document in several calls: `upload`, `webhook` (only with `webhook.url`), `signers` and `send`. `SubmissionStepCompleted` follows each one, already with the remote id on the first. Store the submission in a synchronous listener: it is what lets you continue.

| Where it failed | What you get |
|---|---|
| `upload`, refused or rate limited | The exception itself, and `SubmissionRejected`. With a rate limit, that nothing was created is an inference |
| `upload`, no answer, 5xx, 408, 499 or an unreadable answer | `UnknownOutcome` |
| Any later step | `PartialSubmission`, with `reason` `rate_limited`, `rejected`, `account` or `unknown`. The document exists |

A signer the provider refuses, such as an email it finds invalid, stops the submission with `rejected` before the invitation, although the other signers were added. Fix the email and call `resume()`: it adds only who is missing.

`resume()` never uploads a file. It checks the title and the bytes, and then:

- **With a remote id**, it reads the document and goes by its state, not by `lastStep`. Before the invitation, it registers the webhook, removes repeated lines of your signers, adds the missing emails and sends. After it, it only removes repeated lines and completes the submission. It never removes a signer that is not in your request. A cancelled document raises `ProviderRejected` with the code `canceled`. Any other state, or an email of yours on the document with another role, raises `PartialSubmission`: check it in the panel.
- After the invitation, it does not check that every signer of your request is on the document: compare with `find()`.
- A request with a deadline that has passed is refused. Before the invitation, build it again with a new future deadline: without `expiresAt()` the document is sent with none.
- **Without a remote id**, it lists the safe and always raises `UnknownOutcome`. The candidates are the documents with the expected name, cancelled and completed ones too. The list has no date or signer. Only 10 pages are read, and the message says when there were more. Whether documents in a folder are listed is not confirmed, so an empty list does not prove that nothing was created.

**Lock on your own key around `resume()`, as around `submit()`.** Two at the same time add the same signers twice, and a repeated line keeps the document from completing.

Each call counts against the quota of D4Sign, whose real rule is not known. A resume with an id costs one read and up to three writes, plus one for each repeated line. Wait long after `rate_limited`.

## Sending once

Two clicks on a button, or a job that runs twice, send two documents. Lock on a key of your own, record that you are sending before you send, and do not let the job retry by itself.

<!-- php
MockClient::destroyGlobal();
MockClient::global([
    MockResponse::make(['data' => ['createDocument' => ['id' => 'document-2']]]),
    MockResponse::make(['message' => 'Too Many Attempts.'], 429),
]);
-->

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

// Register once in a service provider. Here each contract has a unique, application-generated title.
// The second event adds the remote id, so the job knows the document exists.
Event::listen([SubmissionStarted::class, SubmissionStepCompleted::class], function (SubmissionStarted|SubmissionStepCompleted $event) {
    $submission = $event->submission;
    if (preg_match('/^Service agreement 2030-([0-9]+)$/D', $submission->title, $matches)) {
        if (! Cache::forever("contract:{$matches[1]}:submission", $submission->toArray())) {
            throw new RuntimeException('Could not save the submission. Sending stopped.');
        }
    }
});

final class SendContract implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // never let the queue repeat a send

    public function __construct(public int $contractId) {}

    public function handle(): void
    {
        // Your key. In a real application, a column of your database instead of the cache.
        $key = "contract:{$this->contractId}:submission";

        Cache::lock("send-{$key}", 120)->get(function () use ($key) {
            if (Cache::has($key)) {
                return; // sent, or may have been
            }

            $request = $this->request();
            ESignature::validate($request); // an invalid request leaves no mark
            if (! Cache::forever($key, [])) {
                throw new RuntimeException('Could not record the attempt. Sending stopped.');
            }

            try {
                $submission = ESignature::submit($request);
            } catch (InvalidRequest|PlanOrPermission|ProviderRejected $exception) {
                // Refused and nothing created: the job may send again. A listener of yours can throw these too.
                if (! isset(Cache::get($key)['remote_id'])) {
                    Cache::forget($key);
                }

                throw $exception;
            } catch (UnknownOutcome $exception) {
                return; // the synchronous listener already stored the submission
            }

            if (! Cache::forever($key, $submission->toArray())) {
                throw new RuntimeException('Document sent. Check the provider before taking any further action.');
            }
        });
    }

    private function request(): SignatureRequest
    {
        return SignatureRequest::make("Service agreement 2030-{$this->contractId}")
            ->document(Document::fromDisk('local', 'contracts/2030-017.pdf'))
            ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));
    }
}

SendContract::dispatchSync(17);
SendContract::dispatchSync(17); // the second time does nothing

echo Cache::get('contract:17:submission')['remote_id'], PHP_EOL;

try {
    SendContract::dispatchSync(18);
} catch (\ElePHPant\ESignature\Exceptions\RateLimited $exception) {
    $stored = Cache::get('contract:18:submission');
    echo Submission::fromArray($stored)->title;
}
```

```text
store false
sent
document-2
store false
refused
Service agreement 2030-18
```

If the listener throws `Could not save the submission. Sending stopped.`, the driver stopped before sending. Fix the cache, acquire the same lock and call `Cache::forget($key)` only if the mark is still `[]` and belongs to that attempt. An empty mark alone does not prove that sending failed.

The second contract gets [HTTP 429](./errors). The synchronous `SubmissionStarted` listener saved the submission before the request left the application. After the wait, pass `Submission::fromArray($stored)` and the original request to [`resume()`](#resume). Keep the mark until you confirm that no document exists. A `SubmissionRejected` event alone is insufficient. A listener of `SubmissionStepCompleted` can also throw after the document was created.

## Errors

See [Errors](./errors) for how to handle each response.
