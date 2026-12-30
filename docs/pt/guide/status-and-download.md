---
description: Consulte quem assinou com find(), entenda o status de um pedido e baixe o arquivo original e o assinado.
---

# Status e download

O `find()` pergunta ao provedor como o pedido está agora. O `download()` devolve o conteúdo de um arquivo. Os dois só leem.

::: warning Em desenvolvimento
Nada foi publicado ainda. Um [webhook](./webhooks) avisa que algo mudou. Chame `find()` para ver como está agora.
:::

## Consultar um pedido

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use ElePHPant\ESignature\Drivers\Autentique\Requests\DownloadFile;
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;

config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
MockClient::global([
    GetDocument::class => MockResponse::make(['data' => ['document' => [
        'id' => 'document-1', 'name' => 'Service agreement 2030-017',
        'signatures_count' => 2, 'signed_count' => 1, 'rejected_count' => 0,
        'files' => ['original' => 'https://example.test/original', 'signed' => 'https://example.test/signed'],
        'signatures' => [
            ['public_id' => 'signer-1', 'email' => 'ann@example.com', 'action' => ['name' => 'SIGN'],
                'signed' => ['created_at' => '2030-01-04T10:00:00.000000Z']],
            ['public_id' => 'signer-2', 'name' => 'Bob Roe', 'action' => ['name' => 'SIGN'],
                'link' => ['short_link' => 'https://example.test/sign/bob']],
        ],
    ]]]),
    DownloadFile::class => MockResponse::make('%PDF-1.7 signed so far'),
]);
-->

```php
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Facades\ESignature;

// Usually $submission->reference(), or the id you stored.
$reference = new RequestReference('autentique', 'document-1');

$remote = ESignature::find($reference);

echo "{$remote->status->value}: {$remote->signedCount} of {$remote->signerCount} signed", PHP_EOL;

foreach ($remote->signers as $signer) {
    echo "{$signer->id} {$signer->status->value}", PHP_EOL;
}
```

```text
pending: 1 of 2 signed
signer-1 signed
signer-2 pending
```

Um `RemoteRequest` tem o `title`, o `status`, os contadores `signerCount`, `signedCount` e `declinedCount`, os `signers`, `createdAt` e `expiresAt`. Cada signatário tem id, nome, e-mail, papel, status, as datas do que aconteceu, o motivo de uma recusa e, para quem assina por link, o `signingUrl`.

O `find()` e o `download()` usam a conexão indicada na referência.

## Status

A Autentique não tem campo de status, então o pacote deriva um da resposta dela. Vale a primeira linha que se aplicar:

| `Status` | Quando |
|---|---|
| `Unknown` | Faltam os contadores, não há signatário ou o documento está marcado como excluído |
| `Completed` | Todos assinaram |
| `Declined` | Alguém recusou, e a recusa para o documento ou ninguém mais pode assinar |
| `Expired` | O prazo passou |
| `Pending` | Todo o resto, inclusive um documento que só parte assinou |

**Parcialmente assinado não é concluído.** Um documento que um de dois assinou está `Pending`.

O `Completed` vem dos contadores. No sandbox, em 30/12/2026, um documento com um signatário foi lido como `Completed` depois que ele assinou. Um documento com dois signatários, que assinaram em paralelo, também foi lido como `Completed` depois que os dois assinaram. Cada caso é uma amostra: três ou mais signatários e a assinatura em ordem não foram observados, nem o evento `document.finished` da Autentique. O `Expired` vem do prazo que você enviou. No sandbox, em 30/12/2026, a página de assinatura de um documento com prazo vencido disse que o documento não existia, enquanto a API continuava a devolvê-lo com o prazo. Foi um documento, com um signatário convidado por e-mail.

## Download

```php
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\Status;

// A signed file may exist before everyone signed, so the status decides.
if ($remote->status === Status::Completed) {
    Illuminate\Support\Facades\Storage::put('signed/2030-017.pdf', ESignature::download($reference, Artifact::Signed));
    echo 'stored';
} else {
    echo 'still open, ', strlen(ESignature::download($reference, Artifact::Signed)), ' bytes of a partial file exist';
}
```

```text
still open, 22 bytes of a partial file exist
```

São dois artefatos. `Artifact::Original` é o arquivo como o provedor o armazena. `Artifact::Signed` é o arquivo com as assinaturas, e no sandbox ele baixou enquanto um de dois signatários ainda não tinha assinado. Confira o status antes de tratá-lo como final.

O conteúdo vem como string. Um arquivo que ainda não existe lança `ArtifactNotAvailable`, e uma resposta que não é PDF lança `ProviderUnavailable`.

## O endereço do arquivo é segredo

A Autentique dá um endereço para cada arquivo, e no sandbox esses endereços baixaram sem autenticação. O pacote:

- tira o endereço da resposta da API, consultada na hora do download;
- só o requisita por `https`, sem o seu token e sem seguir redirecionamento;
- não o coloca nas mensagens de exceção e não registra log.

O endereço continua em `$remote->raw`, que os dumps mascaram e a serialização deixa de fora. Não o guarde, não o registre e não o mande para um navegador. Baixe o arquivo e sirva você mesmo. Uma ferramenta que grava as requisições que a sua aplicação faz, como um middleware global do Saloon, o enxerga.

## O que o hash prova

O `documentHashes` de uma submissão é o SHA-256 dos bytes que você entregou ao pacote. A Autentique reescreve o PDF, então o arquivo do `download(Artifact::Original)` tem outro hash. O pacote não verifica se o arquivo armazenado ou o assinado corresponde ao que você enviou. Se precisar de prova, guarde o seu original e o assinado que baixar.

## Quando uma leitura falha

<!-- php
MockClient::destroyGlobal();
MockClient::global([GetDocument::class => MockResponse::make([
    'errors' => [['message' => 'document_not_found']], 'data' => ['document' => null],
])]);
-->

```php
use ElePHPant\ESignature\Exceptions\ArtifactNotAvailable;
use ElePHPant\ESignature\Exceptions\ProviderUnavailable;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\RequestNotFound;

try {
    ESignature::download($reference, Artifact::Signed);
} catch (ArtifactNotAvailable|ProviderUnavailable|RateLimited $exception) {
    echo 'try again later';
} catch (RequestNotFound $exception) {
    echo "unknown: {$exception->reference->id}";
}
```

```text
unknown: document-1
```

`RequestNotFound` não quer dizer cancelado. Na Autentique, excluir um documento não impede que ele seja assinado, segundo a documentação dela.

Uma leitura é enviada uma vez, como todo o resto. Repetir é seguro, e quando fazer isso é decisão sua. Veja [Erros](./errors).
