---
description: "The Autentique driver of Laravel eSignature: token, sandbox, validation rules, options, limits and personal data."
---

# Autentique

The driver for [Autentique](https://www.autentique.com.br), which creates and sends a document in one call to its GraphQL API.

::: warning In development
Nothing is released yet. The driver validates, sends, resumes, reads, downloads and receives webhooks.
:::

## Settings

| Key | Meaning |
|---|---|
| `driver` | `autentique` |
| `token` | The API token of your account. Checked when the first request is made |
| `sandbox` | Required, `true` or `false`. There is no default |
| `endpoint` | The address of the API. It has to be `https` |
| `timeout`, `connect_timeout` | Seconds. 60 and 10 |
| `reconcile_skew` | Seconds of clock difference that `resume()` tolerates. 300 |
| `max_file_bytes` | The largest file accepted. 5 MB, the limit seen on the free plan; raise it if your plan accepts more |
| `webhook.secrets` | The secrets of your webhook endpoints, one for each. See [Webhooks](./webhooks) |

`validate()` needs no token, so [the fake](./testing) applies these rules in your tests.

## Rules of the local validation

`validate()` and `submit()` check them before anything is sent:

- exactly one document, a PDF, within `max_file_bytes`, with a file name;
- a title and at least one signer;
- no `+` in the mailbox of an email, which Autentique refuses;
- without a channel, a signer with an email is invited by email, and a signer with a name only gets a link. A phone without an email is refused;
- `DeliveryChannel::Email` needs an email. `DeliveryChannel::Link` needs a name and takes no email or phone;
- WhatsApp and SMS are refused, because they have not been tested;
- `order` on every signer, each different, or on none. A repeated or partial order raises `UnsupportedFeature`;
- `order` starts at 1;
- a file name without control characters, such as a line break;
- a `cpf`, when given, with at least one digit;
- the deadline in the future;
- `stopOnRejected: true` only with `refusable: true`;
- no options of another driver.

A text that is not valid UTF-8 raises `InvalidRequest` in `submit()` only, before anything is sent. `validate()` and the fake do not see it.

## Order and options

<!-- php
config()->set('esignature.connections.autentique.sandbox', true);
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Facades\ESignature;

use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueOptions;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;

$sequential = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(email: 'ann@example.com', order: 1))
    ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link, order: 2))
    ->options(new AutentiqueOptions(refusable: true, stopOnRejected: false));

ESignature::validate($sequential);
echo 'valid', PHP_EOL;

try {
    ESignature::validate($sequential->signer(new Signer(phone: '+5511900000000', channel: DeliveryChannel::WhatsApp, order: 3)));
} catch (UnsupportedFeature $exception) {
    echo $exception->feature;
}
```

```text
valid
channel:whatsapp
```

`AutentiqueOptions` has `refusable`, `stopOnRejected` and `folderId`. A `null` keeps the default of Autentique, and its default is to stop the document on a refusal.

`order` makes the document sortable. In the sandbox, on 2026-12-29, only the first signer of a sortable document received the invitation.

`expiresAt()` is sent as the deadline, in UTC. In the sandbox, after the deadline the signing page said that the document did not exist, so the signer could not sign. `find()` still returned the document, as `Expired`.

A `cpf` is sent with the signer, digits only. **There is no guarantee that it restricts who can sign.** In a sandbox test on 2026-12-30, a person logged in to an Autentique account with another CPF saved signed a document created with it. A signer without an account was not tested. Do not use it to check identity.

## Reading

[Status and download](./status-and-download) explains the derived status and the files, and [Submitting](./submitting#resume) the resume. The owner of the account is left out of the signers in every read.

## Webhooks

Two endpoints, documents and signatures, both in JSON, each with its secret. [Webhooks](./webhooks) has the events, the answers and what your listeners must do. The body the provider sends holds more personal data than what you sent, such as birth date, IP address and location of the signers.

## What the provider receives

The title, the message, the deadline, the file, and for each signer the name, email, phone, role and CPF that you give. These are personal data: check your basis for sending them.

## Seen in the sandbox

Checked on 2026-12-29 and 2026-12-30:

- the signed file downloaded while one of two signers had not signed;
- both file addresses downloaded without authentication;
- an unknown id and a deleted document answer the same error;
- a document inside a folder is not listed without that folder;
- the sandbox sends real email;
- Autentique rewrites the PDF, so the stored file differs from yours;
- the owner of the account appears as one more signature, without a role. The driver leaves it out;
- if the owner is also a signer, there is a single signature and no invitation email is sent to them;
- the API allows a limited number of requests per minute (60 on the tested account) and answers HTTP 429 with `Retry-After`.
