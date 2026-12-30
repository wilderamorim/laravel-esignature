---
description: Envie um PDF para assinatura com o Laravel eSignature, guarde a submissão, trate os eventos e o resultado desconhecido.
---

# Envio

O `submit()` envia o pedido ao provedor. Ele pode terminar de três jeitos: o documento foi criado, com certeza não foi criado, ou ninguém sabe.

::: warning Em desenvolvimento
Nada foi publicado ainda. A Autentique já envia documentos. O `resume()` e o `find()` ainda não existem para ela.
:::

## A submissão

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

use ElePHPant\ESignature\Events\SubmissionRejected;
use ElePHPant\ESignature\Events\SubmissionStarted;
use ElePHPant\ESignature\Events\SubmissionStepCompleted;
use Illuminate\Support\Facades\Event;

// Usually in a service provider. Keep these listeners synchronous.
Event::listen(SubmissionStarted::class, function (SubmissionStarted $event) {
    echo 'store ', json_encode($event->submission->completed), PHP_EOL;
    // Contract::find($id)->update(['submission' => $event->submission->toArray()]);
});
Event::listen(SubmissionStepCompleted::class, fn () => print 'sent'.PHP_EOL);
Event::listen(SubmissionRejected::class, fn () => print 'refused'.PHP_EOL);

$submission = ESignature::submit($request);

echo implode(', ', array_keys($submission->toArray()));
```

```text
store false
sent
id, connection, title, document_hashes, started_at, remote_id, last_step, completed
```

A `Submission` é o que a sua aplicação guarda. O `id` é criado pelo pacote antes de qualquer envio, e o `remote_id` é o id que o provedor deu. O `toArray()` e o `Submission::fromArray()` levam e trazem do seu banco. Ela não carrega signatário, link nem dado pessoal além do título. O `$submission->remote`, a resposta do provedor, não é serializado.

O `document_hashes` é o SHA-256 dos bytes que você entregou ao pacote. Não prova o que o provedor armazenou.

## Eventos

| Evento | Quando | Use para |
|---|---|---|
| `SubmissionStarted` | Antes de qualquer envio | Guardar a submissão. Se o listener falhar, nada é enviado |
| `SubmissionStepCompleted` | O provedor criou o documento | Guardar o id remoto |
| `SubmissionRejected` | O provedor com certeza não criou nada | Marcar a tentativa como recusada |

Se um listener de `SubmissionStepCompleted` falhar, o `submit()` lança a exceção desse listener, mas o documento já foi criado e enviado. **Não envie de novo sem conferir**: procure o documento como explicado [abaixo](#quando-o-resultado-e-desconhecido). Guardar o que o `SubmissionStarted` entregou, e não deixar o job se repetir sozinho, protege você de um segundo documento cobrado.

Um resultado desconhecido dispara só o `SubmissionStarted`. Um pedido barrado na validação ou nas opções da conexão não dispara nada.

## Quando o resultado é desconhecido

Tempo esgotado, erro do servidor, um HTTP 408 ou 499, ou uma resposta ilegível lançam `UnknownOutcome`. No sandbox, uma requisição que estourou o tempo tinha criado o documento mesmo assim.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make('', 500)]);
-->

```php
use ElePHPant\ESignature\Exceptions\UnknownOutcome;

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    // The document may exist. Store this and check before doing anything else.
    echo json_encode([
        'completed' => $exception->submission->completed,
        'remoteId' => $exception->submission->remoteId,
    ]);
}
```

```text
store false
{"completed":false,"remoteId":null}
```

**Nunca chame o `submit()` de novo por causa dessa exceção.** Você criaria, e pagaria, um segundo documento. O pacote não repete a chamada e não consegue reconhecer o documento pelo arquivo, porque a Autentique reescreve o PDF.

Por enquanto, procure o documento pelo título no painel da Autentique. No sandbox, habilite antes a exibição de documentos de teste na página de chaves de API do painel, que sem isso os esconde. A Autentique os apaga depois de alguns dias. Um título com um identificador seu, como o número do contrato, facilita. O `resume()` vai ajudar nessa conferência quando o driver da Autentique o tiver.

## Enviar uma vez só

Dois cliques num botão, ou um job que roda duas vezes, enviam dois documentos. Trave uma chave sua e confira o que você guardou antes de enviar.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make(['data' => ['createDocument' => ['id' => 'document-2']]])]);
-->

```php
use Illuminate\Support\Facades\Cache;

$contractId = 17;

Cache::lock("send-contract:{$contractId}", 120)->get(function () use ($request) {
    // Return here if a submission of this contract is already stored.
    ESignature::submit($request);
});

echo 'done';
```

```text
store false
sent
done
```

Se o envio sai de uma fila, não deixe o job se repetir sozinho depois de um `UnknownOutcome`.

## Erros

Uma recusa certa lança a própria exceção. Veja [Erros](./errors).
