---
description: "O driver da D4Sign no Laravel eSignature: conexão, chaves na URL, envio, retomada, erros e o que não foi confirmado."
---

# D4Sign

O driver da [D4Sign](https://d4sign.com.br) está em construção. Ele valida, envia, retoma e consulta um documento. O `download()` lança `UnsupportedFeature`, e ele ainda não cancela nem recebe webhooks.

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
| `folder` | Uma pasta do cofre. Documentada pela D4Sign, não testada |
| `timezone` | O fuso da data do prazo. `America/Sao_Paulo` |
| `max_file_bytes` | 20 MiB. A D4Sign documenta outro endpoint acima de 20 MB, que o pacote não usa |
| `webhook.url` | Um endereço sem query string nem fragmento, registrado em cada documento enviado |
| `webhook.secret` | Entra no fim desse endereço. Letras, números, `.`, `_`, `~` e `-` |
| `max_download_bytes`, `webhook.mac_secret`, `webhook.require_hmac`, `webhook.allow_unverified` | Ainda sem efeito |

A configuração é conferida na primeira requisição. O `sandbox` escolhe `https://sandbox.d4sign.com.br/api/v1` ou `https://secure.d4sign.com.br/api/v1`. O pacote não repete a chamada e não segue redirecionamento.

## As chaves vão na URL

A D4Sign recebe `tokenAPI` e `cryptKey` na query string. O pacote deixa as duas fora das exceções, dos dumps e dos objetos serializados, e nenhuma exceção da camada HTTP sai dele. Ele não consegue esconder a URL de quem fica entre a sua aplicação e a D4Sign.

::: warning
Um middleware global do Saloon, o plugin Laravel do Saloon, o Telescope, o Nightwatch, um agente de APM ou um proxy enxergam a URL inteira, com as duas chaves. Filtre a query string em cada um deles e limite quem pode abrir os registros.
:::

::: danger Use chaves falsas nos testes
Com um `MockClient` do Saloon sem resposta para uma requisição, a `NoMockResponseFoundException` do Saloon chega ao seu teste, e a mensagem dela traz a URL inteira, com as duas chaves. Isso inclui o `Saloon::fake()` do plugin Laravel. Nunca ponha chaves reais no ambiente de teste.
:::

## Enviar um documento

O `submit()` faz até quatro chamadas, cada uma enviada uma vez:

| `lastStep` | Chamada |
|---|---|
| `upload` | Cria o documento a partir do seu arquivo |
| `webhook` | Registra `{webhook.url}/{secret}` no documento, só com `webhook.url` |
| `signers` | Cadastra os signatários |
| `send` | Convida todos por e-mail, de uma vez |

As quatro chamadas contam numa cota cuja regra real não se conhece. [Envio](./submitting#envio-em-passos) mostra o que guardar e como retomar.

```php
use ElePHPant\ESignature\Drivers\D4Sign\D4SignOptions;

$options = new D4SignOptions(
    safe: null,      // null keeps the safe of the connection
    folder: null,    // documented by D4Sign, not tested
    foreign: false,  // true for signers without a Brazilian CPF, for the whole request
);
```

Passe com `$request->options($options)`.

| Do pedido | Na D4Sign |
|---|---|
| `title` | O nome do arquivo, `{title}.pdf`. Não há campo de título |
| `message` | O texto do convite. A API aceita; se aparece no e-mail, não foi visto |
| `expiresAt` | O último dia para assinar, como data no `timezone`. Documentado, não testado |
| `Signer::email` | Obrigatório |
| `Signer::role` | `act` 1, 2, 3, 5 ou 7 |
| `Signer::name`, `Document::name()` | Não são enviados: a D4Sign não tem campo para eles |

Os papéis além de `Role::Sign` foram cadastrados e lidos de volta. O convite, a tela e a conclusão com eles não foram vistos.

O `validate()` recusa antes de qualquer envio:

- mais de um documento, canal diferente de e-mail, `cpf` ou `order` (`UnsupportedFeature`);
- arquivo que não começa com `%PDF-` ou passa de `max_file_bytes`. Essa é a única conferência: a D4Sign aceita arquivo que não é PDF;
- título vazio, com mais de 96 bytes, com espaço numa ponta, ou com `/`, `\`, `"`, caractere de controle ou emoji;
- signatário sem e-mail válido, dois signatários com o mesmo e-mail, prazo no passado ou opções de outro driver (`InvalidRequest`).

## O nome do documento

A D4Sign transforma o nome do arquivo no nome do documento: pontos viram espaços. O `resume()` compara esse nome com o seu título, então ponha nele um identificador seu, como o número do contrato. É como se distinguem dois documentos.

O limite de 96 bytes mantém o nome abaixo dos 100 em que a D4Sign corta; se ela conta bytes ou caracteres, não está confirmado. No sandbox, `& < > : * ? | % #`, acentos e espaços duplos chegaram sem mudança, uma vez. Aspas, barras e emoji não chegaram, e são recusados.

## Webhook do documento

A D4Sign guarda um endereço por documento, e registrar substitui. Um endereço registrado por fora do pacote no mesmo documento é trocado. A relação com o webhook do cofre não está confirmada. Depois que o documento foi enviado, o `resume()` não registra de novo: se você trocar o segredo, os documentos em andamento continuam entregando no endereço antigo. O segredo aparece no log de acesso do seu servidor.

O pacote ainda não recebe webhooks da D4Sign.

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

Isso vale para leitura. [Envio](./submitting#envio-em-passos) diz o que uma escrita que falha lança.

Um id com caracteres além de letras, números e `-` lança `RequestNotFound` sem nenhuma chamada.

## Testado e não confirmado

Visto no sandbox em dezembro de 2026 e janeiro de 2027, quase sempre uma vez: a resposta do `/list`, os `statusId` 2, 3, 4 e 6, o id desconhecido e a cota respondida com HTTP 401.

Não confirmado:

- produção, que nunca foi chamada;
- o prazo, a pasta, e um arquivo que a D4Sign ainda processa quando os signatários são cadastrados;
- o formato da recusa de um signatário por motivo diferente de e-mail inválido;
- os `statusId` 1, 5 e 7, os HTTP 429 e 403, e se o texto da resposta de cota se mantém;
- a cota real de cada método, que não bateu com as 10 por hora documentadas;
- o que vê um signatário com tipo diferente de 1, e se um documento assim é concluído.

Por causa da cota, chame o `find()` numa fila e espere bastante antes de tentar de novo.
