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
| `RateLimited` | Too many requests | `retryAfter`, in seconds | Yes, later |
| `UnknownOutcome` | The document may or may not have been created | `submission`, `candidates` | **Never with `submit()`** |
| `ProviderUnavailable` | A read failed | `httpStatus` | Yes |
| `RequestNotFound` | The provider does not know the id, or the document was deleted | `reference` | No |
| `ArtifactNotAvailable` | The file is not available | `artifact` | Later, unless the document ended without it |
| `InvalidWebhook` | The signature of a webhook is missing or wrong, or no secret is configured | | The provider repeats it |

`find()`, `download()` and `resume()` can raise `RequestNotFound`, `ProviderUnavailable`, `RateLimited`, `PlanOrPermission` and `ProviderRejected`. Only `download()` raises `ArtifactNotAvailable`. See [Status and download](./status-and-download). `InvalidWebhook` comes from `handleWebhook()`. The route of the package turns it into a 401 and does not log it, so a wrong secret shows up as refused deliveries at the provider. See [Webhooks](./webhooks).

That a rate limit refuses the request before doing anything is our reading of HTTP 429. It could not be verified with a creation.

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
    echo "try again in {$exception->retryAfter} seconds";
} catch (InvalidRequest $exception) {
    echo json_encode($exception->errors);
} catch (ESignatureException $exception) {
    echo $exception->getMessage();
}
```

```text
try again in 21 seconds
```

## What an exception never carries

No exception of the HTTP client is attached, not even as `previous`, and no message has the token, an address or the body of an answer. To debug, reproduce the call in the sandbox.

From an answer of the provider, `codes` and `errors` keep only what looks like a code, such as `unavailable_credits` or `format_is_invalid`. Other texts of the provider are left out because they can quote the data you sent. The local validation writes sentences of its own in `errors`.
