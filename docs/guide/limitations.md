---
description: What Laravel eSignature does not do and what has not been verified yet.
---

# Limitations

This page lists what the package does not do and what has not been verified.

## Not in version 0.1

- Providers other than Autentique. D4Sign is planned for 0.2, and [its driver](./d4sign) submits, resumes and reads documents so far.
- More than one file per request, and HTML or Markdown as input.
- Signature position, templates, embedded signing, biometrics, SMS verification and ICP-Brasil certificates.
- Blank and black endorsement, reminders and organization management.
- Cancelling a document. Do it in the panel of the provider.
- A database, a queued job or automatic retries. Your application stores what it needs and decides when to try again.

## D4Sign

- Email invitations only, all at once: no WhatsApp, SMS, link or signing order. No CPF of a signer.
- It does not download, cancel or receive webhooks yet.
- `resume()` without a remote id compares only the name, and can miss a document in a folder or beyond 10 pages.
- Whether quota or credits are used up by a call is not confirmed. The [D4Sign page](./d4sign#tested-and-not-confirmed) lists what was not seen.

## Webhooks

The package does not reorder or deduplicate events: your application does, as [Webhooks](./webhooks#write-the-listener) explains. A webhook has no signed timestamp, so a captured one stays valid. Member webhooks and the form format of the endpoint are not read.

## Resume

`resume()` never adopts a document. It reads only the first page of the search, sees only the folder of the request and validates the request again, so a request whose deadline has passed has to be built again without `expiresAt()`. See [Submitting](./submitting#resume).

## Not verified

The tests against Autentique were made in its sandbox, with a free account, on 2026-12-29 and 2026-12-30. Production and paid plans were not tested.

- Autentique does not confirm the delivery of an SMS: `delivered` stays empty even when the message arrives. Signing from an SMS was not observed, but signing from WhatsApp worked.
- A signer by [WhatsApp or SMS](./autentique#whatsapp-and-sms) with a name was tested on WhatsApp, and the name came back when the document was read and listed. A name with SMS was not sent, and no webhook of a signer by phone was observed.
- Whether an invitation by WhatsApp or SMS uses credit: the balance did not change in the tests, which does not prove that it is free.
- A CPF sent with a signer is not guaranteed to restrict who signs: in one sandbox test, an account with another CPF signed. A signer without an account was not tested.
- In a sortable document, only the invitation of the first signer was observed, not the next one after it signs.
- `Completed` is derived from the counters. In the sandbox it was seen with one signer and with two signing in parallel. Three or more signers and signing in order were not seen.
- Whether [HTTP 429](./errors) always prevents document creation. Check with `resume()` before resubmitting.
- `signature.delivery_failed`, `document.deleted` and `signature.deleted` were not observed. They are read as the provider documents them.
- `document.finished` was seen once, with one signer, and `signature.rejected` once.
- How many times and at which intervals Autentique repeats a webhook. One retry, about two minutes later, was observed for two events.
- A webhook for a signer by link without a user was seen only for the creation of the signature.

## Downloads

The [download limit](./status-and-download) defaults to 20 MiB per file, independently of the upload limit. The application needs enough memory for the returned string.

## File integrity

The package records the SHA-256 of the bytes you hand to it, and nothing more. It does not compare them with what the provider stores, and a provider may rewrite a file it receives. If you need proof, keep your original file and the signed one you download.

## Legal validity

The package does not classify signatures by legal level and makes no statement about their legal validity.

## Personal data in dumps and logs

`var_dump()`, `print_r()`, `dump()` and `dd()` mask the personal data and signing links of signers and signer states, the raw answer of the provider in a remote request, the raw body of a webhook event and the contents of a document made with `fromContents()`. For `dump()` and `dd()`, this is done by the service provider of the package, which Laravel registers by itself.

The public properties still hold the real values, so other ways of reading an object show them:

- `var_export()`, `json_encode()` and whatever logs an object through them;
- `dump()` and `dd()` without the service provider, for example if you turn off its discovery and do not register it;
- a tool that keeps a VarDumper cloner of its own, made before the provider of the package ran.

```php
use ElePHPant\ESignature\Data\Signer;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

$signer = new Signer(email: 'ann@example.com');
$dumped = (new CliDumper)->dump((new VarCloner)->cloneVar($signer), true); // what dump() and dd() show

echo json_encode([
    'print_r shows the address' => str_contains(print_r($signer, true), 'ann@example.com'),
    'dump shows the address' => str_contains((string) $dumped, 'ann@example.com'),
    'json_encode shows the address' => str_contains((string) json_encode($signer), 'ann@example.com'),
]);
```

```json
{
    "print_r shows the address": false,
    "dump shows the address": false,
    "json_encode shows the address": true
}
```

`serialize()` leaves out the raw answer and, in a submission, everything read from the provider. Other objects keep what they hold:

- a serialized `Signer` or `SignatureRequest` carries the personal data of the signers, and the request carries the contents of a document made with `fromContents()`;
- a serialized `SignerState` carries the personal data and the signing link of that signer, and a `RemoteRequest` carries all of its signer states. So does a [webhook event](./webhooks) that has one of them.

Treat queue payloads as sensitive.
