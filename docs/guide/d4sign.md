---
description: "The D4Sign driver of Laravel eSignature: connection, keys in the URL, sending, resuming, errors and what was not confirmed."
---

# D4Sign

The driver for [D4Sign](https://d4sign.com.br) is being built. It validates, submits, resumes and reads a document. `download()` raises `UnsupportedFeature`, and it does not cancel or receive webhooks yet.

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
| `folder` | A folder of the safe. Documented by D4Sign, not tested |
| `timezone` | The one of the date of the deadline. `America/Sao_Paulo` |
| `max_file_bytes` | 20 MiB. D4Sign documents another endpoint above 20 MB, which the package does not use |
| `webhook.url` | An address without a query string or a fragment, registered on each document you submit |
| `webhook.secret` | Added to that address as its last segment. Letters, digits, `.`, `_`, `~` and `-` |
| `max_download_bytes`, `webhook.mac_secret`, `webhook.require_hmac`, `webhook.allow_unverified` | No effect yet |

The settings are checked when the first request is made. `sandbox` chooses `https://sandbox.d4sign.com.br/api/v1` or `https://secure.d4sign.com.br/api/v1`. The package does not retry and follows no redirect.

## The keys are in the URL

D4Sign takes `tokenAPI` and `cryptKey` in the query string. The package keeps both out of its exceptions, dumps and serialized objects, and no exception of the HTTP layer leaves it. It cannot hide the URL from what sits between your application and D4Sign.

::: warning
A global Saloon middleware, the Saloon Laravel plugin, Telescope, Nightwatch, an APM agent or a proxy sees the whole URL, with both keys. Filter the query string in each of them, and limit who can open their records.
:::

::: danger Use fake keys in your tests
With a Saloon `MockClient` that has no answer for a request, `NoMockResponseFoundException` of Saloon reaches your test, and its message holds the whole URL, with both keys. This includes `Saloon::fake()` of the Laravel plugin. Never give your test environment real keys.
:::

## Send a document

`submit()` makes up to four calls, each sent once:

| `lastStep` | Call |
|---|---|
| `upload` | Creates the document from your file |
| `webhook` | Registers `{webhook.url}/{secret}` on the document, only with `webhook.url` |
| `signers` | Adds the signers |
| `send` | Invites them by email, all at once |

Four calls count against a quota of which the real rule is not known. [Submitting](./submitting#sending-in-steps) shows what to store and how to resume.

```php
use ElePHPant\ESignature\Drivers\D4Sign\D4SignOptions;

$options = new D4SignOptions(
    safe: null,      // null keeps the safe of the connection
    folder: null,    // documented by D4Sign, not tested
    foreign: false,  // true for signers without a Brazilian CPF, for the whole request
);
```

Pass it with `$request->options($options)`.

| Of the request | At D4Sign |
|---|---|
| `title` | The file name, `{title}.pdf`. There is no title field |
| `message` | The text of the invitation. Accepted by the API; whether the email shows it was not seen |
| `expiresAt` | The last day to sign, as a date in `timezone`. Documented, not tested |
| `Signer::email` | Required |
| `Signer::role` | `act` 1, 2, 3, 5 or 7 |
| `Signer::name`, `Document::name()` | Not sent: D4Sign has no field for them |

Roles other than `Role::Sign` were added and read back. Their invitation, signing screen and completion were not seen.

`validate()` refuses before anything is sent:

- more than one document, a channel other than email, a `cpf` or an `order` (`UnsupportedFeature`);
- a file that does not start with `%PDF-` or is above `max_file_bytes`. This is the only check: D4Sign accepts a file that is not a PDF;
- a title that is empty, over 96 bytes, with a space at one end, or with `/`, `\`, `"`, a control character or an emoji;
- a signer without a valid email, two signers with the same email, a deadline in the past or the options of another driver (`InvalidRequest`).

## The name of the document

D4Sign turns the file name into the name of the document: dots become spaces. `resume()` compares that name with your title, so put an identifier of yours in it, such as a contract number. It is how you tell two documents apart.

The 96 byte limit keeps the name under the 100 where D4Sign cuts it; whether it counts bytes or characters is not confirmed. In the sandbox, `& < > : * ? | % #`, accents and double spaces arrived unchanged, once. Quotes, slashes and emoji did not, and are refused.

## Webhook of the document

D4Sign keeps one address for each document, and registering replaces it. An address registered outside the package on the same document is replaced. How it relates to the webhook of the safe is not confirmed. Once a document was sent, `resume()` does not register again: after you change the secret, documents in progress still deliver to the old address. The secret appears in the access log of your server.

The package does not receive D4Sign webhooks yet.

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

That is for a read. [Submitting](./submitting#sending-in-steps) says what a failed write raises.

An id with characters other than letters, digits and `-` raises `RequestNotFound` without any call.

## Tested and not confirmed

Seen in the sandbox in December 2026 and January 2027, most of them once: the `/list` answer, `statusId` 2, 3, 4 and 6, the unknown id, and the quota answered with HTTP 401.

Not confirmed:

- production, which was never called;
- the deadline, the folder, and a file that D4Sign is still processing when the signers are added;
- the format of a refused signer other than an invalid email;
- `statusId` 1, 5 and 7, HTTP 429 and 403, and whether the text of the quota answer stays the same;
- the real quota of each method, which did not match the documented 10 per hour;
- what signers with the types other than 1 see, and whether such a document completes.

Because of the quota, call `find()` from a queue and wait long before you try again.
