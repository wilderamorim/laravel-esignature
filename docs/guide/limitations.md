---
description: What Laravel eSignature does not do and what has not been verified yet.
---

# Limitations

This page lists what the package does not do and what has not been verified.

::: warning In development
Nothing is released yet. The public types exist, but there is no driver, so nothing can be sent.
:::

## Not in version 0.1

- Providers other than Autentique. D4Sign is planned for 0.2.
- More than one file per request, and HTML or Markdown as input.
- Signature position, templates, embedded signing, biometrics, SMS verification and ICP-Brasil certificates.
- Blank and black endorsement, reminders and organization management.
- A database, a queued job or automatic retries. Your application stores what it needs and decides when to try again.

## Not verified

- Delivery by WhatsApp and by SMS has not been tested.

## File integrity

The package is designed to record the SHA-256 of the bytes you hand to it, and nothing more. It does not compare them with what the provider stores, and a provider may rewrite a file it receives. If you need proof, keep your original file and the signed one you download.

## Legal validity

The package does not classify signatures by legal level and makes no statement about their legal validity.

## Personal data outside var_dump and print_r

Signers and signer states mask personal data and signing links in `var_dump()` and `print_r()`, and a remote request masks the raw answer of the provider. The public properties still hold the real values, so other tools show them:

- `dump()` and `dd()`, which list public and private properties next to the masked ones;
- `var_export()`, `json_encode()` and whatever logs an object through them.

```php
use ElePHPant\ESignature\Data\Signer;

$signer = new Signer(email: 'ann@example.com');

echo json_encode([
    'print_r shows the address' => str_contains(print_r($signer, true), 'ann@example.com'),
    'json_encode shows the address' => str_contains((string) json_encode($signer), 'ann@example.com'),
]);
```

```json
{
    "print_r shows the address": false,
    "json_encode shows the address": true
}
```

`serialize()` leaves out the raw answer and, in a submission, everything read from the provider. Other objects keep what they hold:

- a serialized `Signer` or `SignatureRequest` carries the personal data of the signers, and the request carries the contents of a document made with `fromContents()`;
- a serialized `SignerState` carries the personal data and the signing link of that signer, and a `RemoteRequest` carries all of its signer states.

Treat queue payloads as sensitive.
