---
description: Install Laravel eSignature, configure the Autentique sandbox, send a first PDF for signature and test it with the fake.
---

# Getting started

Send a first PDF through the Autentique sandbox, then test the same code without calling anyone.

::: warning In development
Nothing is released yet, so the package is not on Packagist. Version 0.1 sends, reads and downloads documents and receives [webhooks](./webhooks).
:::

## Install

It needs PHP 8.3 or newer and Laravel 12 or 13. After the first release:

```sh
composer require elephpant/laravel-esignature
php artisan vendor:publish --tag=esignature-config
```

## Configure the sandbox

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

Leave both secrets blank if you do not use [webhooks](./webhooks). To receive them, set the secret for each endpoint you register and enable `webhooks.enabled` in `config/esignature.php`.

`AUTENTIQUE_SANDBOX` is required and has no default. The token and the address of the API are the same for test and real documents, so the package does not guess: without the flag it raises `InvalidConfiguration` and sends nothing. That way, forgetting it cannot create a real, billed document.

::: danger The sandbox sends real email
A test document is still delivered to its signers. Use addresses of your own.
:::

## Send a document

Put a real PDF on your local disk, here as `contracts/2030-017.pdf`.

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

Illuminate\Support\Facades\Storage::fake('local')->put('contracts/2030-017.pdf', '%PDF-1.7 contract');
config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
MockClient::global([MockResponse::make(['data' => ['createDocument' => [
    'id' => 'document-1', 'name' => 'Service agreement 2030-017',
    'signatures_count' => 1, 'signed_count' => 0, 'rejected_count' => 0,
    'signatures' => [['public_id' => 'signer-1', 'email' => 'ann@example.com', 'action' => ['name' => 'SIGN']]],
]]])]);
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromDisk('local', 'contracts/2030-017.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));

$submission = ESignature::submit($request);

echo json_encode([
    'completed' => $submission->completed,
    'remoteId' => $submission->remoteId,
    'status' => $submission->remote?->status->value,
]);
```

```json
{
    "completed": true,
    "remoteId": "document-1",
    "status": "pending"
}
```

The output above comes from a faked answer. With your token, `remoteId` is the id of the document in Autentique. Keep it.

`completed` means that the document was created and sent. It says nothing about signatures.

`submit()` is not idempotent: calling it twice creates two documents. Before using it in production, read [Submitting](./submitting), above all what to do when the provider does not answer.

## Test without calling the provider

`ESignature::fake()` replaces every connection, so no request leaves your test.

```php
ESignature::fake();

// ... run the code that sends the contract
ESignature::submit($request);

ESignature::assertSubmittedCount(1);
echo 'passed';
```

```text
passed
```

More in [Testing](./testing).
