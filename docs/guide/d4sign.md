---
description: "The D4Sign driver of Laravel eSignature: connection, keys in the URL, reading a document, errors and what was not confirmed."
---

# D4Sign

The driver for [D4Sign](https://d4sign.com.br) is being built. In this version it only reads a document with `find()`. `validate()`, `submit()`, `resume()` and `download()` raise `UnsupportedFeature`, and it does not cancel or receive webhooks.

## Settings

If you published `config/esignature.php` before this version, copy the `d4sign` block of the file shown in [Configuration](./configuration#publish-the-file) into `connections`. Laravel does not merge a new connection into a published file, and without it `ESignature::connection('d4sign')` raises `InvalidConfiguration`.

```ini
D4SIGN_TOKEN_API=
D4SIGN_CRYPT_KEY=
D4SIGN_SANDBOX=true
D4SIGN_SAFE=
```

| Key | Meaning |
|---|---|
| `driver` | `d4sign` |
| `token_api` | The API token of your account |
| `crypt_key` | Optional, as D4Sign documents it. Sent when you set it |
| `sandbox` | Required, `true` or `false`. There is no default |
| `safe` | Required. The id of the safe that receives the documents. Make it in the D4Sign panel |
| `timeout`, `connect_timeout` | Seconds. 60 and 10 |
| `folder`, `timezone`, `max_file_bytes`, `max_download_bytes` | No effect yet |
| `webhook.url` | An address without a query string or a fragment. Nothing is registered yet |
| `webhook.secret`, `webhook.mac_secret`, `webhook.require_hmac`, `webhook.allow_unverified` | No effect yet |

The settings are checked when the first request is made. `sandbox` chooses `https://sandbox.d4sign.com.br/api/v1` or `https://secure.d4sign.com.br/api/v1`. The package does not retry and follows no redirect.

## The keys are in the URL

D4Sign takes `tokenAPI` and `cryptKey` in the query string. The package keeps both out of its exceptions, dumps and serialized objects, and no exception of the HTTP layer leaves it. It cannot hide the URL from what sits between your application and D4Sign.

::: warning
A global Saloon middleware, the Saloon Laravel plugin, Telescope, Nightwatch, an APM agent or a proxy sees the whole URL, with both keys. Filter the query string in each of them, and limit who can open their records.
:::

## Read a document

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

config()->set('esignature.connections.d4sign.token_api', 'test-token');
config()->set('esignature.connections.d4sign.sandbox', true);
config()->set('esignature.connections.d4sign.safe', 'test-safe');
MockClient::global([MockResponse::make([[
    'uuidDoc' => '00000000-0000-4000-8000-000000000001',
    'nameDoc' => 'Service agreement 2030-017 pdf',
    'statusId' => '3',
    'list' => [['key_signer' => 'k1', 'email' => 'ann@example.com', 'signed' => '0', 'type' => '1']],
]])]);
-->

```php
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Facades\ESignature;

$remote = ESignature::find(new RequestReference('d4sign', '00000000-0000-4000-8000-000000000001'));

echo json_encode([
    'title' => $remote->title,
    'status' => $remote->status->value,
    'signed' => "{$remote->signedCount} of {$remote->signerCount}",
]);
```

```json
{
    "title": "Service agreement 2030-017",
    "status": "pending",
    "signed": "0 of 1"
}
```

| `statusId` | `Status` |
|---|---|
| 1 | `Processing` |
| 2 | `Draft` |
| 3 | `Pending` |
| 4 | `Completed` |
| 6 | `Canceled` |
| any other | `Unknown` |

- `providerStatus` holds the `statusId`.
- `Declined` and `Expired` are never given. D4Sign documents that a refusal or a deadline cancels the document, so `Canceled` can mean any of the three.
- `title` is the name of the file without its final ` pdf`. D4Sign turns dots into spaces.
- `createdAt`, `expiresAt` and `signingUrl` are null: this answer has none of them. A view is not reported.
- `declinedCount` is always 0. A signer added twice counts twice.
- `raw` holds the IP address, location and document number of signers. It is masked in dumps and left out of `serialize()`.

## Errors

D4Sign has no error code, so the package tells some answers apart by their text and never copies it.

| Answer | Exception |
|---|---|
| 401 that says the time limit was reached, or 429 | `RateLimited`, with no `retryAfter` |
| Another 401, or 403 | `PlanOrPermission` |
| `File not founded` | `RequestNotFound` |
| Another 4xx | `ProviderRejected` |
| 5xx, no answer, or an answer that cannot be read | `ProviderUnavailable` |

An id with characters other than letters, digits and `-` raises `RequestNotFound` without any call.

## Tested and not confirmed

Seen in the sandbox in December 2026 and January 2027, most of them once: the `/list` answer, `statusId` 2, 3, 4 and 6, the unknown id, and the quota answered with HTTP 401.

Not confirmed:

- production, which was never called;
- `statusId` 1, 5 and 7, HTTP 429 and 403, and whether the text of the quota answer stays the same;
- the real quota of each method, which did not match the documented 10 per hour;
- what signers with the types other than 1 see, and whether such a document completes.

Because of the quota, call `find()` from a queue and wait long before you try again.
