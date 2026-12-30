# Laravel eSignature

[![CI](https://github.com/wilderamorim/laravel-esignature/actions/workflows/ci.yml/badge.svg)](https://github.com/wilderamorim/laravel-esignature/actions/workflows/ci.yml)
[![License](https://img.shields.io/badge/license-MIT-0f766e.svg)](LICENSE)
[![Scrutinizer](https://scrutinizer-ci.com/g/wilderamorim/laravel-esignature/badges/quality-score.png?b=main)](https://scrutinizer-ci.com/g/wilderamorim/laravel-esignature/?branch=main)
[![Build](https://scrutinizer-ci.com/g/wilderamorim/laravel-esignature/badges/build.png?b=main)](https://scrutinizer-ci.com/g/wilderamorim/laravel-esignature/build-status/main)
![Status](https://img.shields.io/badge/status-in%20development-b45309.svg)

![A form with three copies under it: the signature written on the top sheet appears on every copy](.github/art/form.svg)

Send a PDF for electronic signature through Autentique from Laravel. Track who signed, download the files
and receive webhooks. Autentique is the only built-in driver in version 0.1.

> **Nothing is released yet.** Version 0.1 is implemented in this repository, but there is no tag and no package
> on Packagist.

**Documentation:** [English](docs/guide/what-is-it.md) · [Português](docs/pt/guide/what-is-it.md). The site,
`https://wilderamorim.github.io/laravel-esignature/`, is not published yet and goes up with the first release.

## Install

It needs PHP 8.3 or newer and Laravel 12 or 13. After the first release:

```sh
composer require elephpant/laravel-esignature
php artisan vendor:publish --tag=esignature-config
```

Create a token in your [Autentique](https://www.autentique.com.br) account and add these settings to your application’s `.env` file.

```ini
ESIGNATURE_CONNECTION=autentique
AUTENTIQUE_TOKEN=your-token
AUTENTIQUE_SANDBOX=true
AUTENTIQUE_MAX_DOWNLOAD_BYTES=20971520
AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT=
AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE=
```

`ESIGNATURE_CONNECTION` selects the default connection (`autentique`). The optional download limit defaults to 20 MiB (20,971,520 bytes) per file.

Leave both secrets blank if you do not use [webhooks](docs/guide/webhooks.md). To receive them, set the secret for each endpoint you register and enable `webhooks.enabled` in `config/esignature.php`.

`AUTENTIQUE_SANDBOX` is required and has no default, so that forgetting it cannot create a real, billed document.
A sandbox document is still delivered to its signers: use addresses of your own.

## In 30 seconds

This example runs in the test suite of the package, with the provider faked:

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

In your tests, `ESignature::fake()` calls nobody:

```php
use ElePHPant\ESignature\Facades\ESignature;

$fake = ESignature::fake();

// ... run the code that sends the contract
ESignature::submit($request);

$fake->assertSubmittedCount(1);
echo 'passed';
```

```text
passed
```

## Why another signature package

Each provider behaves in ways that are easy to miss until production. These were seen in the Autentique sandbox on
2026-12-29 and 2026-12-30:

| What happens | What the package does about it |
|---|---|
| The request times out, but the document **was created** | `submit()` throws `UnknownOutcome` and never sends again by itself. `resume()` lists the candidates for you to confirm |
| Webhooks arrive **out of order**, and are repeated when the answer fails | Gives each event a `dedupKey`. Your application deduplicates and reads the current state with `find()` |
| A signed file can be downloaded while others **have not signed** | Keeps "file available" and "completed" apart |
| File links work **without authentication** | Masks them in dumps and tells you to treat them as secrets |
| Test and real documents use the **same token and address** | `sandbox` is required in the configuration, with no default |

## Providers

One driver exists. The others are listed to show where the package may go.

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

You can register your own driver with `ESignature::extend()` and check it with `DriverContractTestCase`. See
[Custom drivers](docs/guide/custom-driver.md).

## What version 0.1 does

| Operation | Autentique |
|---|---|
| Validate a request and send one PDF | Yes |
| Invite by email, link, WhatsApp or SMS | Yes |
| Resume an unanswered submission | Yes, you confirm the candidate |
| Read the status and download the files | Yes |
| Receive webhooks | Yes |
| Fake for your tests | Yes |

Still to do: the release itself. [Security](docs/guide/security.md) says what your application has to protect, and
[SECURITY.md](SECURITY.md) how to report a vulnerability. Out of 0.1 on purpose: cancelling,
reminders, templates, field positioning, embedded signing and ICP-Brasil certificates.
[Limitations](docs/guide/limitations.md) also lists what was not verified.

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
