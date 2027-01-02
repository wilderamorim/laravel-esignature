---
description: Receba os webhooks da Autentique com o Laravel eSignature, verificados e transformados em eventos para os seus listeners.
---

# Webhooks

O pacote verifica cada webhook do provedor e despacha eventos do Laravel. Ele não tem banco de dados: os seus listeners decidem o que guardar.

## Ligar a rota

A rota vem desligada. Em `config/esignature.php`:

```php
// config/esignature.php
return [
    // ... the other keys stay as published
    'webhooks' => [
        'enabled' => true,
        'path' => 'esignature/webhooks',
        'middleware' => [],
    ],
];
```

Isso registra `POST /esignature/webhooks/{connection}/{secret?}`, com o nome `esignature.webhook`, fora do grupo `web`, então não há sessão nem token CSRF. Ponha em `middleware` o que quiser, como um limite de requisições.

O último trecho é opcional e existe para um driver que autentica o webhook por um segredo no endereço. O driver da Autentique não o lê: use `/esignature/webhooks/autentique`.

| Resposta | Quando |
|---|---|
| 200, vazia | O webhook foi verificado e todos os listeners terminaram |
| 401 | A assinatura falta ou está errada, ou não há segredo configurado |
| 404 | A conexão não está configurada, ou o driver dela não recebe webhooks |
| 500 | Um listener lançou |

Uma conexão com opções quebradas, como uma sem `driver`, responde 500 e deixa um `InvalidConfiguration` no seu log.

## Cadastrar os endpoints

No painel da Autentique, crie dois endpoints com o mesmo endereço, `https://your-app.example.com/esignature/webhooks/autentique`: um de documento e um de assinatura. Escolha o formato **JSON** nos dois. Corpo de formulário não é lido.

Cada endpoint tem o seu segredo. Configure os dois:

```ini
AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT=
AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE=
```

O driver calcula o HMAC-SHA256 do corpo original com cada segredo preenchido e compara o resultado com `x-autentique-signature`. Sem nenhum segredo, ele recusa todos os webhooks.

**Cada segredo autentica a conexão inteira.** O driver aceita qualquer tipo de evento assinado com um dos dois segredos. Se um deles vazar, troque esse segredo e confira os eventos dos dois tipos no provedor.

## Eventos

| Evento | `providerType` | O que leva além das propriedades comuns |
|---|---|---|
| `RequestUpdated` | `document.created`, `.updated`, `.deleted`, `signature.created`, `.updated`, `.deleted` | `request`, um `RemoteRequest`, só num tipo `document.*` |
| `RequestCompleted` | `document.finished` | `request` |
| `RequestCanceled` | nenhum da Autentique, que não o produz | `request`, que pode ser nulo |
| `SignerViewed` | `signature.viewed` | `signer`, um `SignerState` |
| `SignerSigned` | `signature.accepted` | `signer` |
| `SignerDeclined` | `signature.rejected` | `signer`, com `declineReason` |
| `SignerDeliveryFailed` | `signature.delivery_failed` | `signer` |
| `UnknownWebhookReceived` | qualquer outro, ou um corpo sem a estrutura esperada | |

Todos têm `connection`, `dedupKey`, `providerType`, `reference`, `occurredAt`, `trust` e `raw`, e implementam `ProviderEvent`. Escute essa interface para receber todos.

O `trust` diz até onde dá para acreditar no conteúdo. Todo webhook da Autentique é `Trust::Payload`: a assinatura cobre o corpo inteiro.

A assinatura do dono da conta, que não tem papel, recebe 200 e não despacha nada. Um evento de signatário nunca traz `signingUrl`, e um signatário por link, WhatsApp ou SMS pode vir sem nome e sem e-mail: relacione pelo `signer->id`. O nome e o e-mail vêm só da conta de usuário do signatário, então podem diferir do que você enviou. Nenhum webhook de signatário por telefone foi observado.

## Ler um webhook

A rota faz isso por você. O `handleWebhook()` verifica a requisição e devolve os eventos sem despachar:

<!-- php
use ElePHPant\ESignature\Events\SignerSigned;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
config()->set('esignature.connections.autentique.webhook.secrets', ['document-secret', 'signature-secret']);

$body = json_encode(['url' => 'https://example.test/esignature/webhooks/autentique', 'event' => [
    'id' => 'event-1',
    'type' => 'signature.accepted',
    'data' => [
        'public_id' => 'signer-1',
        'document' => 'document-1',
        'action' => 'Sign',
        'user' => ['name' => 'Ann Doe', 'email' => 'ann@example.com'],
        'signed' => '2030-01-02T03:04:05.000000Z',
    ],
    'created_at' => '2030-01-02T03:04:05.000000Z',
]]);
$request = Illuminate\Http\Request::create('/hooks/acme', 'POST', server: [
    'HTTP_X_AUTENTIQUE_SIGNATURE' => hash_hmac('sha256', $body, 'signature-secret'),
], content: $body);
-->

```php
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Facades\ESignature;

$driver = ESignature::connection('autentique');

if ($driver instanceof ReceivesWebhooks) {
    $result = $driver->handleWebhook($request); // throws InvalidWebhook

    foreach ($result->events as $event) {
        if ($event instanceof SignerSigned) {
            echo json_encode([
                'dedupKey' => $event->dedupKey,
                'type' => $event->providerType,
                'document' => $event->reference?->id,
                'signer' => $event->signer->id,
                'status' => $event->signer->status,
                'trust' => $event->trust,
            ]);
        }
    }
}
```

```json
{
    "dedupKey": "autentique:event-1",
    "type": "signature.accepted",
    "document": "document-1",
    "signer": "signer-1",
    "status": "signed",
    "trust": "payload"
}
```

## Escrever o listener

O pacote deixa três coisas para a sua aplicação.

1. **Deduplicar.** O mesmo evento pode chegar de novo: o provedor repete quando a resposta não é de sucesso. Guarde o `dedupKey` para sempre, num índice único. O webhook não tem data assinada, então um corpo capturado continua válido para sempre, e a chave é também o que barra a repetição maliciosa.
2. **Não confiar na ordem.** Um evento mais antigo pode chegar depois de um mais novo, e o `request` pode estar desatualizado quando você ler. Nunca regrida um estado: chame `find()` antes de agir.
3. **Deixar a falha ser repetida.** Um listener que lança faz a rota responder 500, e o provedor envia o webhook de novo. Grave o `dedupKey` na mesma transação do trabalho, senão a tentativa que falhou passa por repetida e se perde.

<!-- php
config()->set('database.default', 'memory');
config()->set('database.connections.memory', ['driver' => 'sqlite', 'database' => ':memory:']);
Illuminate\Support\Facades\Schema::create('webhook_events', function ($table): void {
    $table->string('dedup_key')->primary();
});
MockClient::global([MockResponse::make(['data' => ['document' => [
    'id' => 'document-1',
    'name' => 'Service agreement 2030-017',
    'signatures_count' => 2,
    'signed_count' => 1,
    'rejected_count' => 0,
    'signatures' => [],
]]])]);
-->

```php
use ElePHPant\ESignature\Events\SignerSigned;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

Event::listen(SignerSigned::class, function (SignerSigned $event) {
    DB::transaction(function () use ($event) {
        // "dedup_key" is unique: a repeated webhook inserts nothing and stops here.
        if (DB::table('webhook_events')->insertOrIgnore(['dedup_key' => $event->dedupKey]) === 0) {
            return;
        }

        // The event is a notice. Ask the provider what is true now.
        $status = ESignature::find($event->reference)->status;

        echo $status->value, PHP_EOL;
    });
});

foreach ([1, 2] as $delivery) {
    Event::dispatch($result->events[0]);
}
```

```text
pending
```

A segunda entrega não imprimiu nada. Uma aplicação real registra o listener num service provider.

Os eventos são despachados um depois do outro, dentro da requisição do provedor. Ponha trabalho demorado numa fila. Um listener em fila recebe o evento sem o `raw`, mas com nomes, e-mails e motivo de recusa dos signatários, então trate a fila como sensível. Com o job enfileirado, o provedor já recebeu o 200 dele, e repetir fica por conta da sua fila.

## O corpo cru

O `raw` é o corpo decodificado, sem a chave `url`, que repete o endereço do seu endpoint. Ele ainda tem dado pessoal, como CPF, data de nascimento, endereço IP e localização dos signatários, e endereços de arquivo que funcionam sem autenticação.

O pacote mascara o `raw` nos dumps e o deixa fora do `serialize()`. Ele não mascara o `json_encode()`, então não registre um evento em log como ele está. Uma ferramenta que grava corpos de requisição, e a página de erro do `APP_DEBUG=true`, veem o webhook antes do pacote.

## Uma conexão por tenant

A rota atende só as conexões do `config/esignature.php`. Para conexões feitas com `build()`, escreva a sua rota fora do grupo `web` e entregue a requisição ao driver:

```php
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Exceptions\InvalidWebhook;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

// In your application the settings of a tenant come from your database.
$tenants = ['acme' => ['driver' => 'autentique', 'webhook' => ['secrets' => ['signature-secret']]]];

Route::post('hooks/{tenant}', function (Request $request, string $tenant) use ($tenants) {
    $driver = ESignature::build($tenants[$tenant] ?? abort(404), "tenant-{$tenant}");

    abort_unless($driver instanceof ReceivesWebhooks, 404);

    try {
        $result = $driver->handleWebhook($request);
    } catch (InvalidWebhook) {
        abort(401);
    }

    foreach ($result->events as $event) {
        Event::dispatch($event);
    }

    return $result->response;
});

echo app()->handle($request)->getStatusCode(); // the request above, posted to /hooks/acme
```

```text
200
```

As opções precisam do `webhook.secrets` daquela conta. O `reference->connection` passa a ser `tenant-{id}`, que a facade não conhece: chame `find()` no driver que você montar para aquele tenant.

## Visto no sandbox

Conferido em 29 e 30/12/2026:

- cada endpoint assina com o seu segredo;
- `document.finished` chegou antes de `signature.accepted` em um documento com um signatário;
- uma recusa mandou `signature.rejected` e `document.updated`, e nenhum `document.finished`;
- os eventos chegaram fora da ordem em que foram criados, inclusive `document.created` depois de `signature.created`;
- depois de uma resposta 500, o mesmo evento voltou cerca de dois minutos depois, com o mesmo id, corpo e assinatura. Só uma repetição de cada foi observada.

Para testar um listener, despache o evento você mesmo: todo evento tem construtor público. O [fake](./testing) não envia webhook.
