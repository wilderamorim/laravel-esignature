---
description: O que o Laravel eSignature faz, o que fica na sua aplicação e as palavras que a documentação usa.
---

# O que é o Laravel eSignature?

É um pacote Laravel que envia um PDF para assinatura eletrônica por um provedor e conta à sua aplicação o que aconteceu com ele. Você escreve o código uma vez, contra o pacote, e um driver fala com o provedor. A versão 0.1 tem um driver, o da [Autentique](./autentique).

::: warning Em desenvolvimento
Nada foi publicado ainda, então o pacote não está no Packagist. O que estas páginas descrevem está no repositório.
:::

## O que ele faz

- Confere o pedido antes de ele sair da sua aplicação.
- Envia um PDF a um ou mais signatários, por e-mail, link, WhatsApp ou SMS.
- Consulta quem assinou ou recusou e deriva um status da resposta do provedor.
- Baixa o arquivo original e o assinado.
- Recebe webhooks, confere a assinatura deles e os transforma em eventos do Laravel.
- Separa o envio que certamente falhou daquele que pode ter criado o documento.
- Troca o provedor por um fake nos seus testes.

## O que fica na sua aplicação

- Escrever o contrato e gerar o PDF.
- Guardar a submissão, os arquivos e o status.
- Decidir quando enviar e quando tentar de novo.
- Deduplicar webhooks e ignorar os atrasados.
- Decidir quem pode mandar mensagem a um telefone, e com que frequência.
- Avaliar se a assinatura tem validade jurídica no seu caso.

O pacote não tem banco de dados, job próprio nem retentativa automática. [Limitações](./limitations) traz a lista inteira.

## Palavras usadas aqui

| Palavra | Significado |
|---|---|
| Provedor | O serviço de assinatura, como a Autentique |
| Driver | A classe que fala com um provedor |
| Conexão | Um driver com as configurações dele, em `connections` na configuração |
| Pedido (`SignatureRequest`) | O que precisa ser assinado e por quem |
| Signatário (`Signer`) | A pessoa que recebe o pedido |
| Submissão (`Submission`) | O registro de uma tentativa de envio, que a sua aplicação guarda |
| Referência (`RequestReference`) | A conexão e o id que permitem achar o pedido de novo |
| Pedido remoto (`RemoteRequest`) | O pedido como está no provedor agora |
| Capacidade | Uma interface que só alguns drivers implementam, como `ReceivesWebhooks` |

## O caminho de um pedido

1. Monte um [pedido](./requests).
2. [Envie](./submitting) e guarde a submissão.
3. Saiba que algo mudou por [webhook](./webhooks).
4. Leia o [status](./status-and-download) com `find()` e baixe o arquivo quando estiver concluído.

Comece por [Primeiros passos](./getting-started).
