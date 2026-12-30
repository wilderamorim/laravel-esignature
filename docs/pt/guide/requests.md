---
description: Monte um pedido de assinatura no Laravel com documentos, signatários, papéis e canais de envio.
---

# Pedidos

Um `SignatureRequest` diz o que precisa ser assinado e por quem. Ele guarda título, documentos, signatários e, se você quiser, uma mensagem, um prazo e opções do driver.

::: warning Em desenvolvimento
Nada foi publicado ainda. O driver da [Autentique](./autentique) já envia um pedido.
:::

## Montar um pedido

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

O pedido é imutável. `document()`, `signer()`, `message()`, `expiresAt()` e `options()` devolvem uma nova instância, então guarde o valor devolvido.

`options()` recebe um objeto que implementa `DriverOptions`. Cada driver traz o seu, como o [`AutentiqueOptions`](./autentique#ordem-e-opcoes).

## Documentos

O documento pode vir de um caminho, de um disk da sua aplicação ou de uma string.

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

O conteúdo é lido quando `contents()` é chamado, e não quando o documento é criado. Um arquivo que não existe ou não pode ser lido lança `InvalidRequest` nesse momento. Sem nome, o pacote usa a última parte do caminho. Com uma string, o nome é obrigatório.

O driver da [Autentique](./autentique) aceita exatamente um PDF por pedido.

## Signatários

O signatário precisa de pelo menos um entre nome, e-mail e telefone. Os outros campos são opcionais.

| Campo | O que é |
|---|---|
| `name` | Nome da pessoa |
| `email` | Endereço de e-mail |
| `phone` | Telefone no formato E.164, como `+5511900000000` |
| `cpf` | CPF |
| `role` | O que a pessoa faz com o documento. O padrão é `Role::Sign` |
| `channel` | Por onde a pessoa é chamada. Sem ele, o driver decide |
| `order` | Posição na ordem de assinatura, começando em 1. Valores iguais assinam em paralelo, onde o driver permitir. A [Autentique](./autentique) os recusa |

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

Sem nome, e-mail nem telefone, o construtor lança `InvalidRequest`:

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

## Papéis

| Caso | Valor |
|---|---|
| `Role::Sign` | `sign` |
| `Role::Approve` | `approve` |
| `Role::Recognize` | `recognize` |
| `Role::Witness` | `witness` |
| `Role::AcknowledgeReceipt` | `acknowledge_receipt` |

## Canais de envio

| Caso | Valor |
|---|---|
| `DeliveryChannel::Email` | `email` |
| `DeliveryChannel::WhatsApp` | `whatsapp` |
| `DeliveryChannel::Sms` | `sms` |
| `DeliveryChannel::Link` | `link` |

Um caso estar nesta lista não significa que todo driver o aceite. O driver da Autentique aceita os quatro, com regras próprias para [WhatsApp e SMS](./autentique#whatsapp-e-sms).

## Dado pessoal

O signatário guarda dado pessoal. O `var_dump()`, o `print_r()`, o `dump()` e o `dd()` mascaram esse dado, mas os logs e o `json_encode()` não. Veja [Limitações](./limitations#dado-pessoal-em-dumps-e-logs) antes de registrar esses objetos em log.
