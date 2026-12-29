# Laravel eSignature

[![CI](https://github.com/wilderamorim/laravel-esignature/actions/workflows/ci.yml/badge.svg)](https://github.com/wilderamorim/laravel-esignature/actions/workflows/ci.yml)
[![License](https://img.shields.io/badge/license-MIT-0f766e.svg)](LICENSE)
![Status](https://img.shields.io/badge/status-in%20development-b45309.svg)

![A form with three copies under it: the signature written on the top sheet appears on every copy](.github/art/form.svg)

Send a PDF for electronic signature from Laravel, follow who signed, download the result and receive webhooks,
through one API for more than one provider. It starts with the Brazilian ones.

> **Nothing is released yet.** The code below is the agreed design of version 0.1 and does not run today.
> There is no package on Packagist.

## How it will look

<!-- no-test: planned API, the classes arrive during version 0.1 -->
```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement')
    ->document(Document::fromDisk('s3', 'contracts/123.pdf'))
    ->signer(new Signer(name: 'Maria Silva', email: 'maria@example.com'));

$submission = ESignature::submit($request);

$remote = ESignature::find($submission->reference());

$remote->status;       // Pending, Completed, Declined...
$remote->signedCount;  // how many people have signed
```

And in your tests, without calling any provider:

<!-- no-test: planned API, the classes arrive during version 0.1 -->
```php
ESignature::fake();

// ... run the code that sends the contract

ESignature::assertSubmittedCount(1);
```

## Why another signature package

Each provider behaves differently in ways that are easy to miss until production. These came up while testing the
real sandboxes, and the design takes them into account:

| What happens | What the package does about it |
|---|---|
| The request times out, but the document **was created** | Throws `UnknownOutcome` with the candidates. It never creates a second document on its own |
| Adding a signer twice creates **two people**, and the document never completes | Looks at what exists before repeating a step |
| Webhooks arrive **out of order** or twice | Gives each event a `dedupKey` and treats it as a notice, not as the truth |
| A signed file can be downloaded while others **have not signed** | Keeps "file available" and "completed" apart |
| Download links often work **without authentication** | Treats every link as a secret |
| A sandbox that is one forgotten flag away from a **real, billed document** | `sandbox` is required in the configuration, with no default |

## Providers

| Provider | Country | Version | State |
|---|---|---|---|
| [Autentique](https://www.autentique.com.br) | Brazil | 0.1 | In development |
| [D4Sign](https://d4sign.com.br) | Brazil | 0.2 | Not implemented yet (researched and tried in the sandbox) |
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

You can already register your own driver with `ESignature::extend()`. The contract tests for drivers are still to come.

## Where version 0.1 stands

| Step | State |
|---|---|
| Repository, CI, architecture tests and documentation site | Done |
| Contracts, data objects, enums and exceptions | Done |
| Manager, facade and configuration | In review |
| Fake and contract tests for drivers | Next |
| Autentique: sending, reading, downloading, webhooks | Planned |
| Guides, security review and release | Planned |

Out of 0.1 on purpose: cancelling, reminders, templates, field positioning, embedded signing, WhatsApp and SMS, and
ICP-Brasil certificates.

## Requirements

PHP 8.3 or newer and Laravel 12 or 13.

## What it will not do

It does not generate your contracts, store your files or decide whether a signature is legally valid. Those stay in
your application, and legal validity depends on your case and jurisdiction.

## Development

Everything runs in Docker, so you need neither PHP nor Node on your machine.

```sh
docker compose run --rm php composer install
docker compose run --rm php composer gate
docker compose run --rm docs sh -c 'npm ci && npm run build'
```

The documentation site lives in [`docs/`](docs), in English and Portuguese.

## License

MIT. See [LICENSE](LICENSE).
