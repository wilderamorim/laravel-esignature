---
description: "Segredos, links de assinatura, endereços de arquivo, webhooks, dados pessoais e ferramentas de monitoramento: o que o Laravel eSignature protege e o que fica com a sua aplicação."
---

# Segurança

Esta página diz o que o pacote protege e o que fica com a sua aplicação. O pacote não passou por auditoria de segurança independente. Para relatar uma falha, siga a [política de segurança](https://github.com/wilderamorim/laravel-esignature/blob/main/SECURITY.md) (em inglês) e não abra uma issue pública.

## Segredos

O token da API lê e cria documentos da sua conta. Cada segredo de webhook permite a quem o tem assinar um webhook que a sua aplicação aceita. Guarde no `.env` ou em um cofre de segredos, nunca no repositório:

```ini
AUTENTIQUE_TOKEN=
AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT=
AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE=
D4SIGN_TOKEN_API=
D4SIGN_CRYPT_KEY=
D4SIGN_WEBHOOK_SECRET=
D4SIGN_MAC_SECRET=
```

O pacote envia o token só para o `endpoint` da conexão, que precisa ser `https`, e não segue redirecionamento. Ele não envia o token para o endereço de um arquivo. O dump do driver e do conector não mostra o token nem os segredos.

A [D4Sign](./d4sign) recebe `tokenAPI` e `cryptKey` na query string de toda requisição, e não num cabeçalho. O pacote deixa as duas fora das exceções, dos dumps e dos objetos serializados, mas um middleware global do Saloon, o Telescope, o Nightwatch, um agente de APM ou um proxy enxergam a URL inteira. Um log vazado é uma chave vazada: filtre a query string.

Eles continuam em texto puro na configuração da sua aplicação: o `config('esignature')`, o arquivo de configuração em cache e qualquer ferramenta que mostre a configuração revelam os valores. Se você guarda um token por tenant, criptografe no banco.

## Links de assinatura

O `SignerState::$signingUrl` abre a página de assinatura daquele signatário, onde o documento pode ser lido, e o provedor pode não pedir login. Trate como senha: entregue só àquele signatário e não coloque em log, ferramenta de análise ou chamado de suporte.

O dump do estado de um signatário mascara o link, e uma `Submission` serializada não o carrega. Um `SignerState` ou um `RemoteRequest` serializado carrega, e o `json_encode()` mostra.

## Endereços de arquivo

Os endereços do arquivo original e do assinado funcionam sem autenticação: quem tem o endereço baixa o arquivo. Eles estão no `RemoteRequest::$raw`.

Use o [`download()`](./status-and-download), que pede o endereço ao provedor naquele momento, exige `https`, não envia o token e não segue redirecionamento. Depois entregue o arquivo pela sua aplicação, com a sua própria conferência de permissão, em vez de passar o endereço para o navegador. O pacote não guarda arquivo.

O pacote não confere quem pode ler um pedido. `find()` e `download()` respondem para qualquer id da conta, então confira se o usuário é dono da referência antes de chamar. Do mesmo jeito, não deixe o que o usuário digita escolher o caminho ou o disco de um `Document`.

## Webhooks

A rota fica desligada até você ligar. Ela não usa nada do corpo enquanto o HMAC-SHA256 dos bytes crus não bater com um dos seus segredos, e sem segredo recusa todo webhook. Veja [Webhooks](./webhooks).

O que a assinatura não garante:

- **Não há proteção contra repetição.** Não existe carimbo de tempo assinado, então um webhook capturado continua válido. Guarde a `dedupKey` para sempre e confirme o estado com `find()`.
- **Não há limite de requisições.** Coloque um em `webhooks.middleware`.

O corpo traz dados pessoais, como CPF, data de nascimento, endereço IP e localização dos signatários, e endereços de arquivo. O `raw` é mascarado nos dumps e fica fora do `serialize()`, mas o `json_encode()` mostra: não registre um evento em log do jeito que ele chega.

## Dados pessoais e LGPD

Para os dados pessoais dos signatários, a sua aplicação é a controladora: você decide o que coletar, para quê, por quanto tempo guardar e como atender os titulares. O pacote não tem banco de dados e não envia nada para o autor dele. Ele não define a base legal nem o prazo de guarda por você, e esta página não é parecer jurídico.

Os dumps mascaram os dados pessoais dos signatários, mas não tudo: veja [Limitações](./limitations#dado-pessoal-em-dumps-e-logs). Um job ou listener em fila pode levar nomes, e-mails e outros dados no payload, inclusive na tabela de jobs com falha.

## O que vai para o provedor

| Operação | Enviado à Autentique |
|---|---|
| `submit()` | O título, a mensagem, o prazo, as opções de assinatura, a pasta, o arquivo e o nome dele, e de cada signatário o nome, e-mail, telefone, canal, papel, ordem e CPF que você informar |
| `resume()` | O título e a pasta, para buscar, ou o id, para ler |
| `find()` e `download()` | O id do documento |

À D4Sign, o `find()` envia o id do documento e as chaves da conta.

Envie só o que a assinatura precisa. Nos webhooks o provedor devolve mais do que você enviou. Um documento de sandbox chega a pessoas de verdade: use endereços e números seus.

Com WhatsApp ou SMS, o provedor escreve para o número que estiver no pedido e pode gastar crédito da sua conta. Decida na sua aplicação quem pode enviar, com que frequência e para quais números.

## Telescope, APM e rastreadores de erro

O mascaramento do pacote não alcança uma ferramenta que grava o tráfego ou lê propriedades públicas.

| O que a ferramenta grava | O que pode ir junto |
|---|---|
| Chamadas que saem, como por um middleware global do Saloon, pelo plugin Laravel ou pelo HTTP sender do Saloon, ou por um agente de APM | O token (na D4Sign, as duas chaves, que vão na URL), o arquivo, os dados dos signatários, links de assinatura e endereços de arquivo |
| Requisições que chegam | O corpo inteiro do webhook e o cabeçalho da assinatura, antes de o pacote ler |
| Eventos e jobs em fila | Os dados do envio, dos signatários e, nos eventos, o `raw` |
| Páginas de erro e rastreadores de erro | Corpos de requisição e variáveis. Mantenha `APP_DEBUG=false` em produção |

Se você usa Telescope, Pulse, um APM ou um rastreador de erros, confira o que cada um grava, filtre esses campos e limite quem pode abrir e por quanto tempo os registros ficam.
