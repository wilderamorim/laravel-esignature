---
description: Every exception of Laravel eSignature, when it is raised and whether it is safe to send the document again.
---

# Errors

Every exception of the package extends `ESignatureException`, which has the public `connection`.

| Exception | When | Public data | Send again? |
|---|---|---|---|
| `InvalidConfiguration` | A connection, driver, token, `sandbox` or other setting is missing or invalid | | After fixing it |
| `InvalidRequest` | The local validation or the provider refused the data | `errors` | After fixing the data |
| `UnsupportedFeature` | The driver does not do what was asked | `feature` | With another request |
| `ProviderRejected` | The provider refused the call; in a submission, nothing was created | `httpStatus`, `codes` | No |
| `PlanOrPermission` | The token, the plan or the credits do not allow it | `codes` | After fixing the account |
| `RateLimited` | Too many requests | `retryAfter` in seconds, if provided | Check a submission with `resume()` first |
| `DownloadTooLarge` | The file exceeds `max_download_bytes` | `maxBytes` | Review the download limit first |
| `UnknownOutcome` | The document may or may not have been created | `submission`, `candidates` | **Never with `submit()`** |
| `PartialSubmission` | A submission sent in steps stopped after the document was created | `submission`, `reason`, `retryAfter` | **Never with `submit()`**: use `resume()` |
| `ProviderUnavailable` | A read failed | `httpStatus` | Yes |
| `RequestNotFound` | The provider does not know the id, or the document was deleted | `reference` | No |
| `ArtifactNotAvailable` | The file is not available | `artifact` | Later, unless the document ended without it |
| `InvalidWebhook` | The signature of a webhook is missing or wrong, or no secret is configured | | The provider repeats it |

`find()`, `download()` and `resume()` can raise `RequestNotFound`, `ProviderUnavailable`, `RateLimited`, `PlanOrPermission` and `ProviderRejected`. Only `download()` raises `ArtifactNotAvailable` or `DownloadTooLarge`. See [Status and download](./status-and-download). `InvalidWebhook` comes from `handleWebhook()`. The route of the package turns it into a 401 and does not log it, so a wrong secret shows up as refused deliveries at the provider. See [Webhooks](./webhooks).

We saw HTTP 429 on reads in the sandbox on 2026-12-29. We could not verify whether Autentique always rejects a submission before creating the document. If `submit()` raises `RateLimited`, wait for `retryAfter` when available. Then call [`resume()`](./submitting#resume) with the submission saved from `SubmissionStarted` and the original request. Check the candidates in `UnknownOutcome`. An empty list does not prove that nothing was created. Confirm with Autentique before sending again.

## A submission that stopped halfway

`PartialSubmission` extends `UnknownOutcome`, so a `catch (UnknownOutcome)` you already have also takes it. The document exists at the provider: do not call `submit()` again. Wait for `retryAfter` when it is set, then call [`resume()`](./submitting#resume) with the saved submission and the original request.

`reason` says why the next step did not happen: `rate_limited`, `rejected`, `account` or `unknown`. It can be null.

Autentique creates and sends a document in one call and does not raise it. [D4Sign](./submitting#sending-in-steps) raises it for any failure after the upload, also when the provider refused that step: the refusal is in `reason`.

## Catch them

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

Illuminate\Support\Facades\Storage::fake('local')->put('contracts/2030-017.pdf', '%PDF-1.7 contract');
config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
MockClient::global([MockResponse::make(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '21'])]);
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromDisk('local', 'contracts/2030-017.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));

use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    echo 'check before sending again';
} catch (RateLimited $exception) {
    if ($exception->retryAfter !== null) {
        echo "wait {$exception->retryAfter} seconds, then ";
    }
    echo 'check the submission with resume()';
} catch (InvalidRequest $exception) {
    echo json_encode($exception->errors);
} catch (ESignatureException $exception) {
    echo $exception->getMessage();
}
```

```text
wait 21 seconds, then check the submission with resume()
```

## What an exception never carries

No exception of the HTTP client is attached, not even as `previous`, and no message has the token, an address or the body of an answer. To debug, reproduce the call in the sandbox.

From an answer of the provider, `codes` and `errors` keep only what looks like a code, such as `unavailable_credits` or `format_is_invalid`. Other texts of the provider are left out because they can quote the data you sent. The local validation writes sentences of its own in `errors`.
