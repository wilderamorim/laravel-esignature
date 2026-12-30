---
description: "O driver Autentique do Laravel eSignature: token, sandbox, regras de validação, opções, limites e dado pessoal."
---

# Autentique

O driver da [Autentique](https://www.autentique.com.br), que cria e envia o documento numa única chamada à API GraphQL dela.

::: warning Em desenvolvimento
Nada foi publicado ainda. O driver valida, envia, retoma, consulta, baixa e recebe webhooks.
:::

## Opções

| Chave | Significado |
|---|---|
| `driver` | `autentique` |
| `token` | O token de API da sua conta. Conferido na primeira requisição |
| `sandbox` | Obrigatório, `true` ou `false`. Não há padrão |
| `endpoint` | O endereço da API. Precisa ser `https` |
| `timeout`, `connect_timeout` | Segundos. 60 e 10 |
| `reconcile_skew` | Segundos de diferença de relógio que o `resume()` tolera. 300 |
| `max_file_bytes` | Limite de envio em bytes. O padrão é 5 MiB |
| `max_download_bytes` | [Limite de download](./status-and-download) por arquivo, em bytes. O padrão é 20 MiB |
| `webhook.secrets` | Os segredos dos seus endpoints de webhook, um de cada. Veja [Webhooks](./webhooks) |

O `validate()` não precisa de token, então [o fake](./testing) aplica essas regras nos seus testes.

## Regras da validação local

O `validate()` e o `submit()` conferem antes de qualquer envio:

- exatamente um documento, um PDF, dentro de `max_file_bytes`, com nome de arquivo;
- um título e ao menos um signatário;
- nenhum `+` no nome da caixa do e-mail, que a Autentique recusa;
- sem canal, quem tem e-mail é convidado por e-mail, e quem só tem nome recebe um link. Telefone sem e-mail é recusado: peça WhatsApp ou SMS;
- `DeliveryChannel::Email` exige e-mail. `DeliveryChannel::Link` exige nome e não aceita e-mail nem telefone;
- `DeliveryChannel::WhatsApp` e `DeliveryChannel::Sms` exigem `phone` e não aceitam `email`; `name` é opcional;
- nesses dois, o `phone`, sem os espaços das pontas, é um `+`, o código do país e o número, só dígitos, de 8 a 15 no total (E.164), como `+5511900000000`;
- `order` em todos os signatários, cada um diferente, ou em nenhum. Ordem repetida ou parcial lança `UnsupportedFeature`;
- `order` começa em 1;
- nome de arquivo sem caractere de controle, como uma quebra de linha;
- `cpf`, quando informado, com ao menos um dígito;
- prazo no futuro;
- `stopOnRejected: true` só com `refusable: true`;
- nada de opções de outro driver.

Um texto que não é UTF-8 válido lança `InvalidRequest` só no `submit()`, antes de qualquer envio. O `validate()` e o fake não o veem.

## Ordem e opções

<!-- php
config()->set('esignature.connections.autentique.sandbox', true);
config()->set('esignature.connections.autentique.token', 'test-token');
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Facades\ESignature;

use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueOptions;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Exceptions\UnsupportedFeature;

$sequential = SignatureRequest::make('Service agreement 2030-017')
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(email: 'ann@example.com', order: 1))
    ->signer(new Signer(name: 'Bob Roe', channel: DeliveryChannel::Link, order: 2))
    ->options(new AutentiqueOptions(refusable: true, stopOnRejected: false));

ESignature::validate($sequential);
echo 'valid', PHP_EOL;

try {
    ESignature::validate($sequential->signer(new Signer(email: 'carol@example.com')));
} catch (UnsupportedFeature $exception) {
    echo $exception->feature;
}
```

```text
valid
partial_signing_order
```

O `AutentiqueOptions` tem `refusable`, `stopOnRejected` e `folderId`. Um `null` mantém o padrão da Autentique, e o padrão dela é parar o documento numa recusa.

Use `new AutentiqueOptions(refusable: true)` para permitir a recusa. No sandbox em 30/12/2026, a página de assinatura só mostrou o botão **Rejeitar** com essa opção.

No sandbox da Autentique em 30/12/2026, quem recebeu um link sem contato precisou se identificar antes de ver o documento. Já o convite por WhatsApp abriu sem login e mostrou o nome do signatário, com CPF e data de nascimento mascarados. Mantenha o link do convite em segredo.

O `order` torna o documento sequencial. No sandbox, em 29/12/2026, só o primeiro signatário de um documento sequencial recebeu o convite.

O `expiresAt()` vai como prazo, em UTC. No sandbox, depois do prazo a página de assinatura disse que o documento não existia, então o signatário não conseguiu assinar. O `find()` continuou a devolver o documento, como `Expired`.

O `cpf` vai junto do signatário, só os dígitos. **Não há garantia de que ele restrinja quem pode assinar.** Num teste em sandbox, em 30/12/2026, uma pessoa logada numa conta Autentique com outro CPF salvo assinou um documento criado com ele. Signatário sem conta não foi testado. Não o use para conferir identidade.

## WhatsApp e SMS

Para a Autentique convidar um signatário pelo telefone, informe o `phone` e diga o canal. O pacote nunca escolhe um desses dois sozinho.

::: danger O sandbox envia mensagem de verdade
Um documento de teste com `DeliveryChannel::WhatsApp` ou `DeliveryChannel::Sms` manda uma mensagem para o número. Também pode consumir crédito da sua conta: o saldo não mudou nos testes de 30/12/2026, o que não prova que seja grátis.
:::

<!-- php
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

MockClient::global([MockResponse::make(['data' => ['createDocument' => [
    'id' => 'document-2', 'name' => 'Service agreement 2030-018',
    'signatures_count' => 2, 'signed_count' => 0, 'rejected_count' => 0,
    'signatures' => [
        ['public_id' => 'signer-1', 'name' => 'Ann Doe', 'email' => null, 'delivery_method' => 'DELIVERY_METHOD_WHATSAPP', 'action' => ['name' => 'SIGN']],
        ['public_id' => 'signer-2', 'name' => 'Bob Roe', 'email' => null, 'delivery_method' => 'DELIVERY_METHOD_SMS', 'action' => ['name' => 'SIGN']],
    ],
]]])]);
-->

```php
$byPhone = SignatureRequest::make('Service agreement 2030-018')
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(name: 'Ann Doe', phone: '+5511900000000', channel: DeliveryChannel::WhatsApp))
    ->signer(new Signer(name: 'Bob Roe', phone: '+5511900000001', channel: DeliveryChannel::Sms));

foreach (ESignature::submit($byPhone)->remote->signers as $signer) {
    echo json_encode([$signer->id, $signer->email, $signer->signingUrl]), PHP_EOL;
}
```

```text
["signer-1",null,null]
["signer-2",null,null]
```

**Guarde o `SignerState::$id`.** O provedor não devolve o telefone e o pacote não devolve link de assinatura para quem recebe o convite por telefone: se a mensagem não chegar, não existe link para mandar no lugar. A Autentique não preenche o e-mail com o que você enviou, mas na leitura o `SignerState::$email` pode trazer o e-mail da conta do signatário; no sandbox ele veio vazio. O `resume()` compara o canal e o nome. No sandbox, em 30/12/2026, um pedido por WhatsApp com nome e telefone foi aceito, e o nome voltou na consulta e na listagem do documento. Foi uma amostra: nome com SMS não foi enviado. Se o `resume()` não oferecer candidato, confira no painel antes de enviar de novo.

Limitar e autorizar esse envio é responsabilidade da sua aplicação: quem pode enviar, com que frequência e para quais números. O pacote confere só o formato do número, e cada mensagem chega a quem for o dono dele e pode gastar crédito da sua conta.

Nos [webhooks](./webhooks), `signer->name` e `signer->email` vêm só da conta de usuário do signatário. Podem faltar ou diferir do que você enviou, então relacione pelo `signer->id`.

O que foi visto no sandbox em 30/12/2026, com um número de telefone:

- os dois canais chegaram ao telefone;
- a mensagem de WhatsApp constou como entregue, e o documento foi assinado a partir dela;
- no SMS, a Autentique não confirma a entrega: `delivered` ficou vazio mesmo com a mensagem no telefone. A falta dele não indica falha, e não se viu assinatura a partir do SMS.

## Leitura

[Status e download](./status-and-download) explica o status derivado e os arquivos, e [Envio](./submitting#retomar) a retomada. O dono da conta fica fora dos signatários em toda leitura.

## Webhooks

Dois endpoints, de documento e de assinatura, ambos em JSON, cada um com o seu segredo. [Webhooks](./webhooks) traz os eventos, as respostas e o que os seus listeners precisam fazer. O corpo que o provedor envia tem mais dado pessoal do que você enviou, como data de nascimento, endereço IP e localização dos signatários.

## O que o provedor recebe

O título, a mensagem, o prazo, o arquivo e, de cada signatário, o nome, o e-mail, o telefone, o papel e o CPF que você informar. São dados pessoais: confira a sua base para enviá-los.

## Visto no sandbox

Conferido em 29 e 30/12/2026:

- o arquivo assinado baixou enquanto um de dois signatários não tinha assinado;
- os endereços dos arquivos baixaram sem autenticação;
- um id desconhecido e um documento excluído respondem o mesmo erro;
- um documento dentro de uma pasta não aparece na lista sem a pasta;
- o sandbox envia e-mail, WhatsApp e SMS de verdade;
- a Autentique reescreve o PDF, então o arquivo armazenado é diferente do seu;
- o dono da conta aparece como uma assinatura a mais, sem papel. O driver a deixa de fora;
- se o dono também é signatário, há uma única assinatura e ele não recebe o e-mail do convite;
- a API permite um número limitado de requisições por minuto (60 na conta testada) e responde HTTP 429 com `Retry-After`.
