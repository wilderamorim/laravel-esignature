---
description: Envie um PDF para assinatura com o Laravel eSignature, guarde a submissão, trate os eventos e o resultado desconhecido.
---

# Envio

O `submit()` envia o pedido ao provedor. O driver pode confirmar a criação, interpretar a resposta como recusa ou informar que o resultado é incerto.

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
| `SubmissionStepCompleted` | Um passo deu certo: o único da Autentique, ou [cada um da D4Sign](#envio-em-passos) | Guardar o id remoto e o passo |
| `SubmissionRejected` | O provedor recusou o pedido | Nada foi criado, mas o HTTP 429 é incerto: reconcilie antes de enviar de novo |

Se um listener de `SubmissionStepCompleted` falhar, o `submit()` lança a exceção desse listener, mas o documento já foi criado: na Autentique ele também foi enviado, na D4Sign os passos depois desse evento não rodaram. **Não envie de novo sem conferir**: procure o documento como explicado [abaixo](#quando-o-resultado-e-desconhecido). Guardar o que o `SubmissionStarted` entregou, e não deixar o job se repetir sozinho, protege você de um segundo documento cobrado.

Um resultado desconhecido dispara só o `SubmissionStarted`. Um pedido barrado na validação ou nas opções da conexão não dispara nada.

## Quando o resultado é desconhecido

Tempo esgotado, erro do servidor, um HTTP 408 ou 499, ou uma resposta ilegível lançam `UnknownOutcome`. No sandbox, uma requisição que estourou o tempo tinha criado o documento mesmo assim.

<!-- php
MockClient::destroyGlobal();
MockClient::global([MockResponse::make('', 500)]);
-->

```php
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\PlanOrPermission;
use ElePHPant\ESignature\Exceptions\ProviderRejected;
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

## Envio em passos

A [D4Sign](./d4sign) cria e envia o documento em várias chamadas: `upload`, `webhook` (só com `webhook.url`), `signers` e `send`. Um `SubmissionStepCompleted` vem depois de cada uma, já com o id remoto na primeira. Guarde a submissão num listener síncrono: é o que permite continuar.

| Onde falhou | O que você recebe |
|---|---|
| `upload`, recusa ou limite | A própria exceção, e `SubmissionRejected`. No limite, que nada foi criado é inferência |
| `upload`, sem resposta, 5xx, 408, 499 ou resposta ilegível | `UnknownOutcome` |
| Qualquer passo seguinte | `PartialSubmission`, com `reason` `rate_limited`, `rejected`, `account` ou `unknown`. O documento existe |

Um signatário recusado pelo provedor, como um e-mail que ele considera inválido, para o envio com `rejected` antes do convite, embora os outros tenham sido cadastrados. Corrija o e-mail e chame o `resume()`: ele cadastra só quem falta.

O `resume()` nunca sobe arquivo. Ele confere o título e os bytes e depois:

- **Com id remoto**, lê o documento e segue pelo estado dele, não pelo `lastStep`. Antes do convite, registra o webhook, remove linhas repetidas dos seus signatários, cadastra os e-mails que faltam e envia. Depois dele, só remove linhas repetidas e conclui a submissão. Nunca remove um signatário que não está no seu pedido. Documento cancelado lança `ProviderRejected` com o código `canceled`. Qualquer outro estado, ou um e-mail seu no documento com outro papel, lança `PartialSubmission`: confira no painel.
- Depois do convite, ele não confere se todos os signatários do seu pedido estão no documento: compare com o `find()`.
- Um pedido com prazo vencido é recusado. Antes do convite, monte de novo com um prazo futuro: sem `expiresAt()` o documento é enviado sem prazo.
- **Sem id remoto**, lista o cofre e sempre lança `UnknownOutcome`. Os candidatos são os documentos com o nome esperado, inclusive cancelados e concluídos. A lista não tem data nem signatário. Só 10 páginas são lidas, e a mensagem avisa quando havia mais. Se documentos em pasta aparecem na lista, não está confirmado, então lista vazia não prova que nada foi criado.

**Use uma trava por uma chave sua em volta do `resume()`, como no `submit()`.** Dois ao mesmo tempo cadastram os mesmos signatários duas vezes, e uma linha repetida impede a conclusão do documento.

Cada chamada conta na cota da D4Sign, cuja regra real não se conhece. Uma retomada com id custa uma leitura e até três escritas, mais uma por linha repetida. Depois de `rate_limited`, espere bastante.

## Enviar uma vez só

Dois cliques num botão, ou um job que roda duas vezes, enviam dois documentos. Trave uma chave sua, registre que está enviando antes de enviar e não deixe o job se repetir sozinho.

<!-- php
MockClient::destroyGlobal();
MockClient::global([
    MockResponse::make(['data' => ['createDocument' => ['id' => 'document-2']]]),
    MockResponse::make(['message' => 'Too Many Attempts.'], 429),
]);
-->

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

// Register once in a service provider. Here each contract has a unique, application-generated title.
// The second event adds the remote id, so the job knows the document exists.
Event::listen([SubmissionStarted::class, SubmissionStepCompleted::class], function (SubmissionStarted|SubmissionStepCompleted $event) {
    $submission = $event->submission;
    if (preg_match('/^Service agreement 2030-([0-9]+)$/D', $submission->title, $matches)) {
        if (! Cache::forever("contract:{$matches[1]}:submission", $submission->toArray())) {
            throw new RuntimeException('Could not save the submission. Sending stopped.');
        }
    }
});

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
            if (! Cache::forever($key, [])) {
                throw new RuntimeException('Could not record the attempt. Sending stopped.');
            }

            try {
                $submission = ESignature::submit($request);
            } catch (InvalidRequest|PlanOrPermission|ProviderRejected $exception) {
                // Refused and nothing created: the job may send again. A listener of yours can throw these too.
                if (! isset(Cache::get($key)['remote_id'])) {
                    Cache::forget($key);
                }

                throw $exception;
            } catch (UnknownOutcome $exception) {
                return; // the synchronous listener already stored the submission
            }

            if (! Cache::forever($key, $submission->toArray())) {
                throw new RuntimeException('Document sent. Check the provider before taking any further action.');
            }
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

echo Cache::get('contract:17:submission')['remote_id'], PHP_EOL;

try {
    SendContract::dispatchSync(18);
} catch (\ElePHPant\ESignature\Exceptions\RateLimited $exception) {
    $stored = Cache::get('contract:18:submission');
    echo Submission::fromArray($stored)->title;
}
```

```text
store false
sent
document-2
store false
refused
Service agreement 2030-18
```

Se o listener lançar `Could not save the submission. Sending stopped.`, o driver parou antes de enviar. Corrija a falha do cache, obtenha o mesmo lock e remova a marca com `Cache::forget($key)` apenas se ela ainda for `[]` e corresponder àquela tentativa. Uma marca vazia sozinha não prova que o envio falhou.

O segundo contrato recebe [HTTP 429](./errors). O listener síncrono de `SubmissionStarted` guardou a submissão antes de a requisição sair da aplicação. Depois da espera, passe `Submission::fromArray($stored)` e o pedido original ao [`resume()`](#retomar). Só remova a marca depois de confirmar que o documento não existe. O evento `SubmissionRejected` sozinho não basta. Um listener de `SubmissionStepCompleted` também pode lançar uma exceção depois da criação do documento.

## Erros

Veja em [Erros](./errors) como tratar cada resposta.
