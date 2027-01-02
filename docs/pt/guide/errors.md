---
description: Cada exceção do Laravel eSignature, quando ela é lançada e se é seguro enviar o documento de novo.
---

# Erros

Toda exceção do pacote estende `ESignatureException`, que tem o público `connection`.

| Exceção | Quando | Dados públicos | Enviar de novo? |
|---|---|---|---|
| `InvalidConfiguration` | Conexão, driver, token, `sandbox` ou outra opção ausente ou inválida | | Depois de corrigir |
| `InvalidRequest` | A validação local ou o provedor recusou os dados | `errors` | Depois de corrigir os dados |
| `UnsupportedFeature` | O driver não faz o que foi pedido | `feature` | Com outro pedido |
| `ProviderRejected` | O provedor recusou a chamada; num envio, nada foi criado | `httpStatus`, `codes` | Não |
| `PlanOrPermission` | O token, o plano ou os créditos não permitem | `codes` | Depois de ajustar a conta |
| `RateLimited` | Requisições demais | `retryAfter` em segundos, se informado | Confira o envio com `resume()` antes |
| `DownloadTooLarge` | O arquivo ultrapassa `max_download_bytes` | `maxBytes` | Confira o limite de download antes |
| `UnknownOutcome` | O documento pode ou não ter sido criado | `submission`, `candidates` | **Nunca com `submit()`** |
| `PartialSubmission` | Um envio em passos parou depois de o documento ter sido criado | `submission`, `reason`, `retryAfter` | **Nunca com `submit()`**: use `resume()` |
| `ProviderUnavailable` | Uma leitura falhou | `httpStatus` | Sim |
| `RequestNotFound` | O provedor não conhece o id, ou o documento foi excluído | `reference` | Não |
| `ArtifactNotAvailable` | O arquivo não está disponível | `artifact` | Depois, a menos que o documento tenha terminado sem ele |
| `InvalidWebhook` | A assinatura de um webhook falta ou está errada, ou não há segredo configurado | | O provedor repete |

`find()`, `download()` e `resume()` podem lançar `RequestNotFound`, `ProviderUnavailable`, `RateLimited`, `PlanOrPermission` e `ProviderRejected`. Só o `download()` lança `ArtifactNotAvailable` ou `DownloadTooLarge`. Veja [Status e download](./status-and-download). O `InvalidWebhook` vem do `handleWebhook()`. A rota do pacote o transforma em 401 e não o registra em log, então um segredo errado aparece como entregas recusadas no provedor. Veja [Webhooks](./webhooks).

No sandbox em 29/12/2026, vimos HTTP 429 em consultas. Não confirmamos se a Autentique sempre recusa o envio antes de criar o documento. Se `submit()` lançar `RateLimited`, aguarde o prazo de `retryAfter` quando informado. Depois, chame [`resume()`](./submitting#retomar) com a submissão guardada em `SubmissionStarted` e o pedido original. Confira os candidatos de `UnknownOutcome`. Uma lista vazia não prova que nada foi criado. Confirme na Autentique antes de reenviar.

## Um envio que parou no meio

`PartialSubmission` estende `UnknownOutcome`, então um `catch (UnknownOutcome)` que você já tem também a pega. O documento existe no provedor: não chame `submit()` de novo. Aguarde o `retryAfter` quando houver e chame [`resume()`](./submitting#retomar) com a submissão guardada e o pedido original.

`reason` diz por que o passo seguinte não aconteceu: `rate_limited`, `rejected`, `account` ou `unknown`. Pode ser nulo.

A Autentique cria e envia o documento numa chamada só e não a lança. A [D4Sign](./submitting#envio-em-passos) a lança em qualquer falha depois do upload, também quando o provedor recusou aquele passo: a recusa aparece em `reason`.

## Tratar

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

Illuminate\Support\Facades\Storage::fake('local')->put('contracts/2030-017.pdf', '%PDF-1.7 contract');
config()->set('esignature.connections.autentique.token', 'test-token');
config()->set('esignature.connections.autentique.sandbox', true);
MockClient::global([MockResponse::make(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '21'])]);
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromDisk('local', 'contracts/2030-017.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));

use ElePHPant\ESignature\Exceptions\ESignatureException;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use ElePHPant\ESignature\Exceptions\RateLimited;
use ElePHPant\ESignature\Exceptions\UnknownOutcome;

try {
    ESignature::submit($request);
} catch (UnknownOutcome $exception) {
    echo 'check before sending again';
} catch (RateLimited $exception) {
    if ($exception->retryAfter !== null) {
        echo "wait {$exception->retryAfter} seconds, then ";
    }
    echo 'check the submission with resume()';
} catch (InvalidRequest $exception) {
    echo json_encode($exception->errors);
} catch (ESignatureException $exception) {
    echo $exception->getMessage();
}
```

```text
wait 21 seconds, then check the submission with resume()
```

## O que uma exceção nunca leva

Nenhuma exceção do cliente HTTP vai anexada, nem como `previous`, e nenhuma mensagem tem o token, um endereço ou o corpo de uma resposta. Para depurar, reproduza a chamada no sandbox.

De uma resposta do provedor, `codes` e `errors` guardam só o que tem cara de código, como `unavailable_credits` ou `format_is_invalid`. Os outros textos do provedor ficam de fora porque podem repetir os dados que você enviou. A validação local escreve em `errors` frases próprias.
