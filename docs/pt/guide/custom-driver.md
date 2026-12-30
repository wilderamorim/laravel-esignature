---
description: Escreva em Laravel um driver para outro provedor de assinatura e confira com a suíte de contrato.
---

# Drivers próprios

Um driver liga o pacote a um provedor. Implemente `ElePHPant\ESignature\Contracts\Driver`, registre e rode a suíte de contrato sobre ele.

::: warning Em desenvolvimento
Nada foi publicado ainda. A interface e a suíte ainda podem mudar antes da versão 0.1.
:::

## Registrar

O `ESignature::extend()` recebe o nome que a opção `driver` de uma conexão usa e uma função que cria o driver. Chame no método `boot()` de um service provider. O exemplo desta página é um driver para um provedor imaginário, o Acme.

<!-- php
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeApi;
use ElePHPant\ESignature\Tests\Fixtures\Acme\AcmeDriver;
-->

```php
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Contracts\Foundation\Application;

// Usually in config/esignature.php, under "connections".
config()->set('esignature.connections.acme', ['driver' => 'acme']);

ESignature::extend('acme', function (Application $app, array $config, string $name) {
    return new AcmeDriver($name, new AcmeApi); // your driver and your client
});

echo ESignature::connection('acme')->connection();
```

```text
acme
```

## O que um driver precisa fazer

| Método | Regra |
|---|---|
| `connection()` | Devolve o nome com que foi criado |
| `validate()` | Sem chamada HTTP. Lança `InvalidRequest` ou `UnsupportedFeature` |
| `submit()` | Valida, dispara os eventos e devolve a `Submission`. Não é idempotente |
| `resume()` | Confirma um envio. Nunca cria documento e nunca adota um por palpite |
| `find()` | Devolve um `RemoteRequest` ou lança `RequestNotFound` |
| `download()` | Devolve o conteúdo do arquivo ou lança `ArtifactNotAvailable` |

Quem dispara os eventos é o driver, para que eles saiam também quando a aplicação chama `ESignature::connection('acme')`:

1. `SubmissionStarted`, antes da primeira chamada. A aplicação guarda a submissão num listener, e se o listener falhar nada é enviado.
2. `SubmissionStepCompleted`, depois de cada passo que dá certo. O último leva a submissão com `completed` igual a `true`.
3. `SubmissionRejected`, quando o provedor recusou e nada foi criado, inclusive por limite de chamadas.

Quando o driver não sabe se o documento foi criado, lança `UnknownOutcome` com a submissão. Na dúvida, essa é a resposta: errar para o outro lado cria um segundo documento.

Nenhuma exceção do cliente HTTP sai do driver, nem como `previous`, e nenhuma mensagem leva URL, token ou corpo.

## O driver de exemplo

<<< ../../../tests/Fixtures/Acme/AcmeDriver.php

## A suíte de contrato

`DriverContractTestCase` é um caso de teste que confere o driver contra essas regras. Ela precisa do [Orchestra Testbench](https://github.com/orchestral/testbench):

```sh
composer require --dev orchestra/testbench
```

Estenda e escreva três métodos:

- `driver()` devolve o driver em teste;
- `request()` devolve um pedido que o driver aceita, com um documento e um signatário;
- `arrange()` recebe um `Scenario` e simula o provedor de acordo.

| Cenário | O provedor simulado precisa |
|---|---|
| `SubmitSucceeds` | Aceitar o envio |
| `SubmitRejected` | Recusar, para o `submit()` lançar `ProviderRejected`, e responder às leituras do `resume()` sem encontrar nada |
| `SubmitOutcomeUnknown` | Não responder ao envio e responder às leituras do `resume()` |
| `SubmitRateLimited` | Limitar as chamadas, para o `submit()` lançar `RateLimited` |
| `RequestPending` | Aceitar e informar o pedido como pendente, com o título do `request()` |
| `RequestMissing` | Não conhecer id nenhum |
| `SignedNotAvailable` | Aceitar e não ter arquivo assinado |

Este é o teste do driver de exemplo. Ele roda com os testes do pacote:

<<< ../../../tests/Contract/AcmeDriverContractTest.php

A suíte confere que:

1. o `validate()` não faz chamada HTTP;
2. um pedido inválido é recusado antes de qualquer chamada HTTP e sem eventos;
3. os eventos saem na ordem no sucesso, na recusa e no resultado desconhecido. Nada é enviado quando um listener de `SubmissionStarted` falha, e nenhum envio de resultado desconhecido é anunciado como concluído;
4. a `Submission` sobrevive a `toArray()` e `fromArray()` e não carrega signatário;
5. o `resume()` nunca cria nem adota documento, e recusa um pedido com outro título ou outro conteúdo;
6. as exceções são as do pacote, sem `previous` e sem o token na mensagem.

Duas coisas ficam fora do alcance da suíte, então confira em testes seus:

- No `resume()`, ela olha os eventos, a submissão que vem na exceção e os candidatos. Uma escrita que não muda nada disso passa despercebida.
- No `validate()`, ela só tenta um pedido sem nada dentro. Teste cada regra do seu driver.

O token conferido é o de `esignature.connections.{nome}.token`. Se o seu driver o tira de outro lugar, sobrescreva `token()`.

::: warning O que a suíte não vê
Ela conta as chamadas feitas com o [Saloon](https://docs.saloon.dev) e recusa as que não têm mock. Outros clientes HTTP ela não vê, inclusive o `Http` do Laravel. Com um deles, sobrescreva `providerCalls()` para devolver quantas chamadas chegaram ao provedor, como faz o teste acima. Sem isso, as conferências sobre chamadas ao provedor não provam nada.
:::

A suíte liga o `Saloon\Config::preventStrayRequests()`, que continua ligado pelo resto do processo de testes. Um teste posterior que envie uma requisição do Saloon sem mock falha. A suíte liga uma vez só: se os seus testes chamarem `Saloon\Config::allowStrayRequests()`, ela não liga de novo.

Para testar uma aplicação que usa o seu driver, o `ESignature::fake()` cria o driver com a sua factory e só chama o `validate()` dele. Nem a factory nem o construtor podem fazer chamada HTTP. Veja [Testes](./testing).
