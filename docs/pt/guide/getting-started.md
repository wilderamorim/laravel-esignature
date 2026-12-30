---
description: Instale o Laravel eSignature, configure o sandbox da Autentique, envie o primeiro PDF para assinatura e teste com o fake.
---

# Primeiros passos

Envie um primeiro PDF pelo sandbox da Autentique e depois teste o mesmo código sem chamar ninguém.

::: warning Em desenvolvimento
Nada foi publicado ainda, então o pacote não está no Packagist. A versão 0.1 já envia, consulta e baixa documentos e recebe [webhooks](./webhooks).
:::

## Instalar

Precisa de PHP 8.3 ou mais novo e Laravel 12 ou 13. Depois do primeiro lançamento:

```sh
composer require elephpant/laravel-esignature
php artisan vendor:publish --tag=esignature-config
```

## Configurar o sandbox

Crie um token na sua conta da [Autentique](https://www.autentique.com.br) e preencha o `.env` da aplicação.

```ini
ESIGNATURE_CONNECTION=autentique
AUTENTIQUE_TOKEN=your-token
AUTENTIQUE_SANDBOX=true
AUTENTIQUE_MAX_DOWNLOAD_BYTES=20971520
AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT=
AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE=
```

`ESIGNATURE_CONNECTION` escolhe a conexão padrão (`autentique`). O limite de download é opcional e vale para cada arquivo. O padrão é 20 MiB (20.971.520 bytes).

Deixe os dois segredos em branco se não usar [webhooks](./webhooks). Para recebê-los, preencha o segredo de cada endpoint que cadastrar e ative `webhooks.enabled` em `config/esignature.php`.

O `AUTENTIQUE_SANDBOX` é obrigatório e não tem valor padrão. O token e o endereço da API são os mesmos para documento de teste e de verdade, então o pacote não adivinha: sem a opção, ele lança `InvalidConfiguration` e não envia nada. Assim, esquecê-la não cria um documento real e cobrado.

::: danger O sandbox envia e-mail de verdade
Um documento de teste também é entregue aos signatários. Use endereços seus.
:::

## Enviar um documento

Coloque um PDF de verdade no seu disco local, aqui como `contracts/2030-017.pdf`.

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

A saída acima vem de uma resposta simulada. Com o seu token, o `remoteId` é o id do documento na Autentique. Guarde-o.

`completed` quer dizer que o documento foi criado e enviado. Não diz nada sobre assinaturas.

O `submit()` não é idempotente: chamar duas vezes cria dois documentos. Antes de usar em produção, leia [Envio](./submitting), principalmente o que fazer quando o provedor não responde.

## Testar sem chamar o provedor

O `ESignature::fake()` substitui todas as conexões, então nenhuma requisição sai do seu teste.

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

Mais em [Testes](./testing).
