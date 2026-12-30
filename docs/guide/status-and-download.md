---
description: Read who signed with find(), understand the status of a request and download the original and signed files.
---

# Status and download

`find()` asks the provider how a request is now. `download()` returns the contents of a file. Both read and change nothing.

::: warning In development
Nothing is released yet. A [webhook](./webhooks) tells you that something changed. Call `find()` to see the current state.
:::

## Read a request

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use ElePHPant\ESignature\Drivers\Autentique\Requests\DownloadFile;
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;

config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
MockClient::global([
    GetDocument::class => MockResponse::make(['data' => ['document' => [
        'id' => 'document-1', 'name' => 'Service agreement 2030-017',
        'signatures_count' => 2, 'signed_count' => 1, 'rejected_count' => 0,
        'files' => ['original' => 'https://example.test/original', 'signed' => 'https://example.test/signed'],
        'signatures' => [
            ['public_id' => 'signer-1', 'email' => 'ann@example.com', 'action' => ['name' => 'SIGN'],
                'signed' => ['created_at' => '2030-01-04T10:00:00.000000Z']],
            ['public_id' => 'signer-2', 'name' => 'Bob Roe', 'action' => ['name' => 'SIGN'],
                'link' => ['short_link' => 'https://example.test/sign/bob']],
        ],
    ]]]),
    DownloadFile::class => MockResponse::make('%PDF-1.7 signed so far'),
]);
-->

```php
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Facades\ESignature;

// Usually $submission->reference(), or the id you stored.
$reference = new RequestReference('autentique', 'document-1');

$remote = ESignature::find($reference);

echo "{$remote->status->value}: {$remote->signedCount} of {$remote->signerCount} signed", PHP_EOL;

foreach ($remote->signers as $signer) {
    echo "{$signer->id} {$signer->status->value}", PHP_EOL;
}
```

```text
pending: 1 of 2 signed
signer-1 signed
signer-2 pending
```

A `RemoteRequest` has the `title`, the `status`, the counters `signerCount`, `signedCount` and `declinedCount`, the `signers`, `createdAt` and `expiresAt`. Each signer has an id, name, email, role, status, the dates of what happened, the reason of a refusal and, for a signer by link, the `signingUrl`.

`find()` and `download()` use the connection named in the reference.

## Status

Autentique has no status field, so the package derives one from its answer. The first line that applies wins:

| `Status` | When |
|---|---|
| `Unknown` | The counters are missing, there is no signer or the document is marked as deleted |
| `Completed` | Everyone signed |
| `Declined` | Someone refused, and the refusal stops the document or nobody else can sign |
| `Expired` | The deadline has passed |
| `Pending` | Anything else, including a document that only some have signed |

**Partly signed is not completed.** A document that one of two has signed is `Pending`.

`find()` derives `Completed` from the counters. In the sandbox on 2026-12-30, we saw it with one signer and with two signing in parallel. We saw the [webhook](./webhooks) `document.finished` once, with one signer. We did not test three or more signers or a full signing sequence.

`Expired` comes from the deadline you set. In the same sandbox, an expired invitation led to a page saying the document did not exist. The API still returned the document and its deadline.

## Download

```php
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\Status;

// A signed file may exist before everyone signed, so the status decides.
if ($remote->status === Status::Completed) {
    Illuminate\Support\Facades\Storage::put('signed/2030-017.pdf', ESignature::download($reference, Artifact::Signed));
    echo 'stored';
} else {
    echo 'still open, ', strlen(ESignature::download($reference, Artifact::Signed)), ' bytes of a partial file exist';
}
```

```text
still open, 22 bytes of a partial file exist
```

There are two artifacts. `Artifact::Original` is the file as the provider stores it. `Artifact::Signed` is the file with the signatures, and in the sandbox it downloaded while one of two signers had not signed yet. Check the status before treating it as final.

`download()` returns the PDF as a string. A missing file address, HTTP 404 or HTTP 425 raises `ArtifactNotAvailable`. HTTP 429 raises `RateLimited`. Other responses must have HTTP 200 and start with `%PDF-` or the driver raises `ProviderUnavailable`.

The signed PDF can be larger than the upload. Set `max_download_bytes` on the connection independently of `max_file_bytes`. The default is 20 MiB per file. To change it on the default Autentique connection, set `AUTENTIQUE_MAX_DOWNLOAD_BYTES` to a positive integer in bytes.

A file exactly at the limit is accepted. If `Content-Length` exceeds the limit, the driver stops at the headers. It also checks each chunk as it arrives, even without that header. On overflow it discards the partial file and throws `DownloadTooLarge`. The exception’s `maxBytes` tells you the limit.

## File addresses are secrets

Autentique gives an address for each file, and in the sandbox those addresses downloaded without authentication. The package:

- takes the address from the answer of the API, asked for at the moment of the download;
- requests it only over `https`, without your token and without following a redirect;
- keeps it out of its exception messages, and logs nothing.

The address is still in `$remote->raw`, which dumps mask and serialization leaves out. Do not store it, log it or send it to a browser. Download the file and serve it yourself. A tool that records the outgoing requests of your application, such as a global Saloon middleware, sees it.

## What the hash proves

`documentHashes` of a submission is the SHA-256 of the bytes you handed to the package. Autentique rewrites the PDF, so the file from `download(Artifact::Original)` has another hash. The package does not check that the stored or signed file corresponds to what you sent. If you need proof, keep your original file and the signed one you download.

## When a read fails

<!-- php
MockClient::destroyGlobal();
MockClient::global([GetDocument::class => MockResponse::make([
    'errors' => [['message' => 'document_not_found']], 'data' => ['document' => null],
])]);
-->

```php
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;

try {
    ESignature::download($reference, Artifact::Signed);
} catch (ArtifactNotAvailable|ProviderUnavailable|RateLimited $exception) {
    echo 'try again later';
} catch (RequestNotFound $exception) {
    echo "unknown: {$exception->reference->id}";
}
```

```text
unknown: document-1
```

`RequestNotFound` does not mean canceled. In Autentique, deleting a document does not stop it from being signed, according to its documentation.

A read is sent once, like everything else. Repeating it is safe, and it is your decision when. See [Errors](./errors).
