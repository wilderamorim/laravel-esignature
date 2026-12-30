---
description: Teste com ESignature::fake() uma aplicação Laravel que envia documentos para assinatura, sem nenhuma chamada ao provedor.
---

# Testes

O `ESignature::fake()` permite testar o código que envia e acompanha documentos sem chamar um provedor.

::: danger O Http::fake() não alcança este pacote
O cliente HTTP do pacote é o [Saloon](https://docs.saloon.dev). O `Http::fake()` e o `Http::preventStrayRequests()` do Laravel não têm efeito sobre ele, então um teste sem `ESignature::fake()` chama o provedor de verdade. Como proteção, chame `Saloon\Config::preventStrayRequests()` uma vez na preparação dos seus testes: a partir daí, qualquer chamada sem mock do Saloon falha.
:::

::: warning Em desenvolvimento
Nada foi publicado ainda. Os exemplos usam a conexão padrão `autentique`, sem token: o fake aplica as regras do driver e não chama ninguém.
:::

## Ligar o fake

Chame `fake()` no começo do teste, antes de o seu código pegar o manager ou um driver. Ele troca o manager na facade e no container. Daí em diante toda conexão é um driver falso, inclusive as montadas com `build()`. Um manager ou driver obtido antes do `fake()` continua real: ele chama o provedor, e as asserções não o enxergam.

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Facades\ESignature;

$fake = ESignature::fake();

// The code under test would do this part.
$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'))
    ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link));

$submission = ESignature::submit($request);

echo json_encode([
    'completed' => $submission->completed,
    'connection' => $submission->connection,
]);
```

```json
{
    "completed": true,
    "connection": "autentique"
}
```

O `submit()` dispara `SubmissionStarted` e `SubmissionStepCompleted`, como um driver faz, então os seus listeners rodam.

## Asserções

```php
use ElePHPant\ESignature\Data\SignatureRequest;

$fake->assertSubmitted();
$fake->assertSubmitted(fn (SignatureRequest $sent, string $connection) => $sent->title === 'Service agreement 2030-017');
$fake->assertSubmittedCount(1);

echo 'passed';
```

```text
passed
```

| Asserção | Passa quando |
|---|---|
| `assertSubmitted($callback)` | Ao menos um pedido foi enviado. Com callback, ele precisa devolver `true` para um deles. Recebe o pedido e o nome da conexão |
| `assertNothingSubmitted()` | Nenhum pedido foi enviado |
| `assertSubmittedCount($count)` | Foi enviada exatamente essa quantidade de pedidos |

Um pedido conta como enviado assim que sai, qualquer que seja a resposta. Uma recusa e um envio sem resposta contam, então `assertSubmittedCount(1)` mostra que o seu código não enviou de novo. Um pedido barrado na validação não conta.

Os mesmos métodos funcionam pela facade, como em `ESignature::assertNothingSubmitted()`.

## Acompanhar um pedido

O `find()` devolve o que foi enviado, como pendente, com um estado por signatário. Quem assina por link recebe um endereço inventado em `https://example.test/`. Um signatário por WhatsApp ou SMS vem sem e-mail e sem link, e o fake não manda mensagem nem simula entrega. Use `markSigned()` e `markDeclined()` para o pedido andar. Sem o id do signatário, o `markSigned()` assina por todos que ainda não responderam.

```php
use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Facades\ESignature;

$reference = $submission->reference();
[$ann, $bob] = ESignature::find($reference)->signers;

$fake->markSigned($reference, $ann->id);
$partial = ESignature::find($reference);

$fake->markSigned($reference);
$done = ESignature::find($reference);

echo $partial->status->value, ' ', $partial->signedCount, PHP_EOL;
echo $done->status->value, ' ', $done->signedCount, PHP_EOL;
echo str_starts_with(ESignature::download($reference, Artifact::Signed), '%PDF-') ? 'signed file' : 'other';
```

```text
pending 1
completed 2
signed file
```

O `download()` com `Artifact::Original` devolve um PDF diferente do que você enviou, porque o provedor pode reescrever o arquivo que recebe. O `Artifact::Signed` lança `ArtifactNotAvailable` até alguém assinar. Um id que o fake não criou lança `RequestNotFound`.

Um pedido recusado:

```php
use ElePHPant\ESignature\Facades\ESignature;

$other = ESignature::submit($request)->reference();
$fake->markDeclined($other, ESignature::find($other)->signers[0]->id, 'Wrong amount.');

$declined = ESignature::find($other);

echo $declined->status->value, ': ', $declined->signers[0]->declineReason;
```

```text
declined: Wrong amount.
```

## Falhas

O `throwOnNextSubmit()` faz o próximo envio falhar com a exceção que você passar. `ProviderRejected`, `InvalidRequest`, `PlanOrPermission` e `RateLimited` também disparam `SubmissionRejected`.

```php
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Facades\ESignature;

$fake->throwOnNextSubmit(new RateLimited('Too many requests.', retryAfter: 30));

try {
    ESignature::submit($request);
} catch (RateLimited $exception) {
    echo $exception->retryAfter;
}
```

```text
30
```

O `unknownOutcomeOnNextSubmit()` cobre o caso mais difícil: o provedor não respondeu, e o documento pode existir. Por padrão o fake o cria, então o `resume()` o oferece como candidato. Com `unknownOutcomeOnNextSubmit(created: false)` não há candidato. O `resume()` nunca escolhe um sozinho.

```php
use ElePHPant\ESignature\Exceptions\UnknownOutcome;
use ElePHPant\ESignature\Facades\ESignature;

$fake = ESignature::fake(); // a new fake starts empty
$fake->unknownOutcomeOnNextSubmit();

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    $unanswered = $exception->submission;
}

try {
    ESignature::resume($unanswered, $request);
} catch (UnknownOutcome $exception) {
    $candidate = $exception->candidates[0];
}

// Your application checked that the candidate is the right one.
$resumed = ESignature::resume($unanswered->withRemoteId($candidate->id), $request);

$fake->assertSubmittedCount(1);
echo $resumed->completed ? 'confirmed' : 'open';
```

```text
confirmed
```

## Validação

O fake usa a validação do driver configurado para a conexão, então um pedido que o driver recusa também falha no seu teste. Uma conexão não configurada aceita qualquer pedido. Uma conexão configurada cujo driver não está registrado lança `InvalidConfiguration` quando um pedido é validado ou enviado. Sem o fake, o `connection()` já a lança.

Na conexão `autentique`, valem as [regras da Autentique](./autentique#regras-da-validacao-local):

```php
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Facades\ESignature;

try {
    ESignature::submit($request->signer(new Signer(email: 'ann+test@example.com')));
} catch (InvalidRequest $exception) {
    echo implode(', ', array_keys($exception->errors));
}
```

```text
signers.2.email
```

O `build()` recusa o que o de verdade recusa, como o nome de uma conexão configurada ou um driver não registrado.

## O que o fake não faz

- Não falha com um nome de conexão que não está configurado. Depois de um envio feito com `build()`, o `ESignature::find()`, o `download()` e o `resume()` passam no teste, enquanto na sua aplicação o manager real lança `InvalidConfiguration`. Chame no driver: `ESignature::build(...)->find($reference)`.
- Não aplica regra de plano, limite nem prazo. Um pedido vencido continua pendente.
- Não envia webhook. Para testar o seu listener, dispare o evento você mesmo.
- Não tem capacidades.
- Separa os documentos pelo nome da conexão, não pelo token. Num teste sobre tenants, dê um nome a cada um.
- Não segue a ordem dos signatários: dá para assinar em qualquer ordem.
