---
description: Build a signature request in Laravel with documents, signers, roles and delivery channels.
---

# Requests

A `SignatureRequest` says what has to be signed and by whom. It holds a title, documents, signers and, if you want, a message, a deadline and options of the driver.

::: warning In development
Nothing is released yet. The [Autentique](./autentique) driver can send a request.
:::

## Build a request

<!-- php
use Illuminate\Support\Facades\Storage;

Storage::fake('contracts');
Storage::disk('contracts')->put('2030/service.pdf', '%PDF-1.7 from a disk');
$path = tempnam(sys_get_temp_dir(), 'pdf');
file_put_contents($path, '%PDF-1.7 from a path');
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;

$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromDisk('contracts', '2030/service.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'))
    ->signer(new Signer(name: 'Bob Roe', email: 'bob@example.com'))
    ->message('Please read and sign.')
    ->expiresAt(new DateTimeImmutable('2030-03-31 18:00:00 UTC'));

echo json_encode([
    'title' => $request->title,
    'files' => array_map(fn (Document $document) => $document->name(), $request->documents),
    'signers' => count($request->signers),
    'expires_at' => $request->expiresAt?->format(DATE_ATOM),
]);
```

```json
{
    "title": "Service agreement 2030-017",
    "files": ["service.pdf"],
    "signers": 2,
    "expires_at": "2030-03-31T18:00:00+00:00"
}
```

Requests are immutable. `document()`, `signer()`, `message()`, `expiresAt()` and `options()` each return a new instance, so keep the returned value.

`options()` takes an object that implements `DriverOptions`. Each driver brings its own, such as [`AutentiqueOptions`](./autentique#order-and-options).

## Documents

A document can come from a path, from a disk of your application or from a string.

```php
use ElePHPant\ESignature\Data\Document;

$fromPath = Document::fromPath($path, 'contract.pdf');
$fromDisk = Document::fromDisk('contracts', '2030/service.pdf');
$fromString = Document::fromContents('%PDF-1.7 from a string', 'receipt.pdf');

foreach ([$fromPath, $fromDisk, $fromString] as $document) {
    echo $document->name(), ': ', $document->contents(), PHP_EOL;
}
```

```text
contract.pdf: %PDF-1.7 from a path
service.pdf: %PDF-1.7 from a disk
receipt.pdf: %PDF-1.7 from a string
```

The contents are read when `contents()` is called, not when the document is created. A file that does not exist or cannot be read raises `InvalidRequest` at that moment. Without a name, the package uses the last part of the path. With a string, the name is required.

The [Autentique](./autentique) driver takes exactly one PDF per request.

## Signers

A signer needs at least one of name, email or phone. The other fields are optional.

| Field | Meaning |
|---|---|
| `name` | Name of the person |
| `email` | Email address |
| `phone` | Phone in E.164 format, such as `+5511900000000` |
| `cpf` | Brazilian taxpayer number |
| `role` | What the person does with the document. The default is `Role::Sign` |
| `channel` | How the person is reached. Without it, the driver decides |
| `order` | Position in the signing order, starting at 1. Equal values sign in parallel, where the driver allows it. [Autentique](./autentique) refuses them |

```php
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\Role;

$witness = new Signer(
    name: 'Carol Poe',
    email: 'carol@example.com',
    phone: '+5511900000000',
    cpf: '00000000000',
    role: Role::Witness,
    channel: DeliveryChannel::Email,
    order: 2,
);

echo $witness->role->value, ' / ', $witness->channel?->value, ' / ', $witness->order;
```

```text
witness / email / 2
```

Without a name, an email or a phone, the constructor raises `InvalidRequest`:

```php
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Exceptions\InvalidRequest;

try {
    new Signer(cpf: '00000000000');
} catch (InvalidRequest $exception) {
    echo json_encode($exception->errors);
}
```

```json
{"signer": ["Give a name, an email or a phone."]}
```

## Roles

| Case | Value |
|---|---|
| `Role::Sign` | `sign` |
| `Role::Approve` | `approve` |
| `Role::Recognize` | `recognize` |
| `Role::Witness` | `witness` |
| `Role::AcknowledgeReceipt` | `acknowledge_receipt` |

## Delivery channels

| Case | Value |
|---|---|
| `DeliveryChannel::Email` | `email` |
| `DeliveryChannel::WhatsApp` | `whatsapp` |
| `DeliveryChannel::Sms` | `sms` |
| `DeliveryChannel::Link` | `link` |

A case in this list does not mean that every driver accepts it. The Autentique driver accepts all four, with its own rules for [WhatsApp and SMS](./autentique#whatsapp-and-sms).

## Personal data

A signer holds personal data. `var_dump()`, `print_r()`, `dump()` and `dd()` mask it, but logs and `json_encode()` do not. See [Limitations](./limitations#personal-data-in-dumps-and-logs) before you log these objects.
