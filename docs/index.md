---
layout: home
title: Laravel eSignature
description: A unified electronic signature API for Laravel. In development, with nothing released yet.
hero:
  name: Laravel eSignature
  text: One electronic signature API for Laravel
  tagline: Send a PDF for signature, follow who signed and receive webhooks. Not released yet.
  actions:
    - theme: brand
      text: Get started
      link: /guide/getting-started
    - theme: alt
      text: What is it?
      link: /guide/what-is-it
features:
  - title: No second document by accident
    details: An unanswered submission raises `UnknownOutcome` and is never sent again by itself.
  - title: Webhooks as events
    details: The signature is checked and each event has a `dedupKey`.
  - title: Tests without the provider
    details: '`ESignature::fake()` calls nobody.'
  - title: Sandbox always explicit
    details: There is no default, so a real document is never a forgotten setting.
---

## In 30 seconds

<!-- php
ElePHPant\ESignature\Facades\ESignature::fake();
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017')
    // Stand-in bytes: pass your own PDF, for example with Document::fromPath().
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));

$submission = ESignature::submit($request); // store it

$remote = ESignature::find($submission->reference());

echo "{$remote->status->value}: {$remote->signedCount} of {$remote->signerCount} signed";
```

```text
pending: 0 of 1 signed
```

## Providers

| Provider | Country | Version | State |
|---|---|---|---|
| [Autentique](https://www.autentique.com.br) | Brazil | 0.1 | Implemented, not released |
| [D4Sign](https://d4sign.com.br) | Brazil | 0.2 | Not implemented yet (researched and tried in its sandbox in December 2026) |
| [Clicksign](https://www.clicksign.com) | Brazil | To be decided | Not implemented |
| [ZapSign](https://zapsign.com.br) | Brazil | To be decided | Not implemented |
| [DocuSign](https://www.docusign.com) | United States | To be decided | Not implemented |
| [Dropbox Sign](https://sign.dropbox.com) | United States | To be decided | Not implemented |
| [Adobe Acrobat Sign](https://www.adobe.com/acrobat/business/sign.html) | United States | To be decided | Not implemented |
| [PandaDoc](https://www.pandadoc.com) | United States | To be decided | Not implemented |
| [signNow](https://www.signnow.com) | United States | To be decided | Not implemented |
| [Yousign](https://yousign.com) | France | To be decided | Not implemented |
| [Universign](https://www.universign.com) | France | To be decided | Not implemented |
| [ValidSign](https://www.validsign.eu) | Netherlands | To be decided | Not implemented |

Autentique comes first and D4Sign second. The order of the others is not a promise, and a third provider comes before 1.0.

You can register your own driver with `ESignature::extend()`.
