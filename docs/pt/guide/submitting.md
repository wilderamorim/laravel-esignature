---
description: Envie um PDF para assinatura com o Laravel eSignature, guarde a submissão, trate os eventos e o resultado desconhecido.
---

# Envio

O `submit()` envia o pedido ao provedor. Ele pode terminar de três jeitos: o documento foi criado, com certeza não foi criado, ou ninguém sabe.

::: warning Em desenvolvimento
Nada foi publicado ainda. A Autentique envia e retoma. O que acontece depois do envio chega por [webhook](./webhooks).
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
    $unanswered = $exception->submission;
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

## Retomar

O `resume()` ajuda a conferir um envio sem resposta. Ele nunca cria documento e nunca adota um por palpite. Passe a submissão guardada e o mesmo pedido de novo: o título e os bytes do documento precisam ser os enviados, senão ele lança `InvalidRequest`.

<!-- php
use ElePHPant\ESignature\Drivers\Autentique\Requests\GetDocument;
use ElePHPant\ESignature\Drivers\Autentique\Requests\SearchDocuments;

$found = [
    'id' => 'document-7', 'name' => 'Service agreement 2030-017', 'created_at' => gmdate('Y-m-d\TH:i:s.000000\Z'),
    'signatures_count' => 1, 'signed_count' => 0, 'rejected_count' => 0,
    'signatures' => [['public_id' => 'signer-1', 'email' => 'ann@example.com', 'action' => ['name' => 'SIGN']]],
];
MockClient::destroyGlobal();
MockClient::global([
    SearchDocuments::class => MockResponse::make(['data' => ['documents' => ['data' => [$found]]]]),
    GetDocument::class => MockResponse::make(['data' => ['document' => $found]]),
]);
$stored = $unanswered->toArray();
-->

```php
use ElePHPant\ESignature\Data\Submission;

$submission = Submission::fromArray($stored); // what you saved from the exception

try {
    ESignature::resume($submission, $request);
} catch (UnknownOutcome $exception) {
    foreach ($exception->candidates as $candidate) {
        echo "candidate {$candidate->id}", PHP_EOL;
    }
}

// After you checked that the candidate is yours, in the panel or with find() and download():
$confirmed = ESignature::resume($submission->withRemoteId('document-7'), $request);

echo json_encode(['completed' => $confirmed->completed, 'remoteId' => $confirmed->remoteId]);
```

```text
candidate document-7
sent
{"completed":true,"remoteId":"document-7"}
```

Sem id remoto, o `resume()` sempre lança `UnknownOutcome`. Os `candidates` são os documentos com exatamente aquele título, criados não antes da submissão (com tolerância de `reconcile_skew` segundos) e com os mesmos signatários: os e-mails, os nomes de quem assina por link e, no [WhatsApp e SMS](./autentique#whatsapp-e-sms), o canal e o nome. Pode vir nenhum, um ou vários. Nenhum deles é prova, porque o mesmo título e os mesmos signatários podem ser de outro arquivo.

Com o `withRemoteId()`, o `resume()` consulta aquele id no provedor, confere que o título é o seu e devolve a submissão concluída. Ele dispara o `SubmissionStepCompleted` se a submissão não estava concluída. Um id que o provedor não conhece lança `RequestNotFound`, e um de outro título lança `InvalidRequest`.

Conheça os limites:

- **Uma lista vazia não prova que nada foi criado.** Só a primeira página, de 60 documentos, é lida.
- A busca olha a pasta do `AutentiqueOptions::$folderId`. Sem ela, não enxerga documentos dentro de pastas.
- O `resume()` valida o pedido antes, então um pedido com prazo que já passou lança `InvalidRequest`. Nesse caso, monte o pedido de novo sem o `expiresAt()`, com o mesmo título e os mesmos documentos, e chame o `resume()`. Ele nunca envia o prazo.
- Você também pode procurá-lo no painel da Autentique pelo título. No sandbox, habilite antes a exibição de documentos de teste na página de chaves de API, que sem isso os esconde.

Um título com um identificador seu, como o número do contrato, facilita essa conferência. Chamar o `submit()` de novo é decisão sua, depois de olhar.

## Enviar uma vez só

Dois cliques num botão, ou um job que roda duas vezes, enviam dois documentos. Trave uma chave sua, registre que está enviando antes de enviar e não deixe o job se repetir sozinho.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make(['data' => ['createDocument' => ['id' => 'document-2']]])]);
-->

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

final class SendContract implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // never let the queue repeat a send

    public function __construct(public int $contractId) {}

    public function handle(): void
    {
        // Your key. In a real application, a column of your database instead of the cache.
        $key = "contract:{$this->contractId}:submission";

        Cache::lock("send-{$key}", 120)->get(function () use ($key) {
            if (Cache::has($key)) {
                return; // sent, or may have been
            }

            $request = $this->request();
            ESignature::validate($request); // an invalid request leaves no mark
            Cache::forever($key, []); // stays on any failure from here on

            try {
                $submission = ESignature::submit($request);
            } catch (UnknownOutcome $exception) {
                Cache::forever($key, $exception->submission->toArray()); // to resume() later

                return;
            }

            Cache::forever($key, $submission->toArray());
        });
    }

    private function request(): SignatureRequest
    {
        return SignatureRequest::make("Service agreement 2030-{$this->contractId}")
            ->document(Document::fromDisk('local', 'contracts/2030-017.pdf'))
            ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));
    }
}

SendContract::dispatchSync(17);
SendContract::dispatchSync(17); // the second time does nothing

echo Cache::get('contract:17:submission')['remote_id'];
```

```text
store false
sent
document-2
```

Qualquer outra falha faz o job falhar e deixa a marca vazia. Só a remova quando souber que nada foi criado. O `SubmissionRejected` só é disparado nesse caso, então o listener dele é um bom lugar. Não decida pela classe da exceção: um listener de `SubmissionStepCompleted` pode lançar qualquer uma delas depois de o documento ter sido criado.

## Erros

Uma recusa certa lança a própria exceção. Veja [Erros](./errors).
