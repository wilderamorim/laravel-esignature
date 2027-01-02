---
description: "O driver da D4Sign no Laravel eSignature: conexão, chaves na URL, consulta de documento, erros e o que não foi confirmado."
---

# D4Sign

O driver da [D4Sign](https://d4sign.com.br) está em construção. Nesta versão ele só consulta um documento com `find()`. `validate()`, `submit()`, `resume()` e `download()` lançam `UnsupportedFeature`, e ele não cancela nem recebe webhooks.

## Configuração

Se você publicou o `config/esignature.php` antes desta versão, copie para dentro de `connections` o bloco `d4sign` do arquivo mostrado em [Configuração](./configuration#publicar-o-arquivo). O Laravel não mescla uma conexão nova num arquivo já publicado, e sem ela o `ESignature::connection('d4sign')` lança `InvalidConfiguration`.

```ini
D4SIGN_TOKEN_API=
D4SIGN_CRYPT_KEY=
D4SIGN_SANDBOX=true
D4SIGN_SAFE=
```

| Chave | Significado |
|---|---|
| `driver` | `d4sign` |
| `token_api` | O token de API da sua conta |
| `crypt_key` | Opcional, conforme a documentação da D4Sign. É enviada quando você preenche |
| `sandbox` | Obrigatória, `true` ou `false`. Não há padrão |
| `safe` | Obrigatória. O id do cofre que recebe os documentos. Crie no painel da D4Sign |
| `timeout`, `connect_timeout` | Segundos. 60 e 10 |
| `folder`, `timezone`, `max_file_bytes`, `max_download_bytes` | Ainda sem efeito |
| `webhook.url` | Um endereço sem query string nem fragmento. Nada é registrado ainda |
| `webhook.secret`, `webhook.mac_secret`, `webhook.require_hmac`, `webhook.allow_unverified` | Ainda sem efeito |

A configuração é conferida na primeira requisição. O `sandbox` escolhe `https://sandbox.d4sign.com.br/api/v1` ou `https://secure.d4sign.com.br/api/v1`. O pacote não repete a chamada e não segue redirecionamento.

## As chaves vão na URL

A D4Sign recebe `tokenAPI` e `cryptKey` na query string. O pacote deixa as duas fora das exceções, dos dumps e dos objetos serializados, e nenhuma exceção da camada HTTP sai dele. Ele não consegue esconder a URL de quem fica entre a sua aplicação e a D4Sign.

::: warning
Um middleware global do Saloon, o plugin Laravel do Saloon, o Telescope, o Nightwatch, um agente de APM ou um proxy enxergam a URL inteira, com as duas chaves. Filtre a query string em cada um deles e limite quem pode abrir os registros.
:::

## Consultar um documento

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

config()->set('esignature.connections.d4sign.token_api', 'test-token');
config()->set('esignature.connections.d4sign.sandbox', true);
config()->set('esignature.connections.d4sign.safe', 'test-safe');
MockClient::global([MockResponse::make([[
    'uuidDoc' => '00000000-0000-4000-8000-000000000001',
    'nameDoc' => 'Service agreement 2030-017 pdf',
    'statusId' => '3',
    'list' => [['key_signer' => 'k1', 'email' => 'ann@example.com', 'signed' => '0', 'type' => '1']],
]])]);
-->

```php
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Facades\ESignature;

$remote = ESignature::find(new RequestReference('d4sign', '00000000-0000-4000-8000-000000000001'));

echo json_encode([
    'title' => $remote->title,
    'status' => $remote->status->value,
    'signed' => "{$remote->signedCount} of {$remote->signerCount}",
]);
```

```json
{
    "title": "Service agreement 2030-017",
    "status": "pending",
    "signed": "0 of 1"
}
```

| `statusId` | `Status` |
|---|---|
| 1 | `Processing` |
| 2 | `Draft` |
| 3 | `Pending` |
| 4 | `Completed` |
| 6 | `Canceled` |
| qualquer outro | `Unknown` |

- `providerStatus` guarda o `statusId`.
- `Declined` e `Expired` nunca aparecem. A D4Sign documenta que a recusa e o prazo vencido cancelam o documento, então `Canceled` pode ser qualquer um dos três.
- `title` é o nome do arquivo sem o ` pdf` final. A D4Sign transforma pontos em espaços.
- `createdAt`, `expiresAt` e `signingUrl` são nulos: essa resposta não traz nenhum deles. Visualização não é informada.
- `declinedCount` é sempre 0. Um signatário cadastrado duas vezes conta duas vezes.
- `raw` traz o endereço IP, a localização e o documento dos signatários. É mascarado nos dumps e fica fora do `serialize()`.

## Erros

A D4Sign não tem código de erro, então o pacote distingue algumas respostas pelo texto e nunca o copia.

| Resposta | Exceção |
|---|---|
| 401 que diz que o tempo limite foi atingido, ou 429 | `RateLimited`, sem `retryAfter` |
| Outro 401, ou 403 | `PlanOrPermission` |
| `File not founded` | `RequestNotFound` |
| Outro 4xx | `ProviderRejected` |
| 5xx, sem resposta, ou resposta ilegível | `ProviderUnavailable` |

Um id com caracteres além de letras, números e `-` lança `RequestNotFound` sem nenhuma chamada.

## Testado e não confirmado

Visto no sandbox em dezembro de 2026 e janeiro de 2027, quase sempre uma vez: a resposta do `/list`, os `statusId` 2, 3, 4 e 6, o id desconhecido e a cota respondida com HTTP 401.

Não confirmado:

- produção, que nunca foi chamada;
- os `statusId` 1, 5 e 7, os HTTP 429 e 403, e se o texto da resposta de cota se mantém;
- a cota real de cada método, que não bateu com as 10 por hora documentadas;
- o que vê um signatário com tipo diferente de 1, e se um documento assim é concluído.

Por causa da cota, chame o `find()` numa fila e espere bastante antes de tentar de novo.
